<?php
/* V2.1028 Push notifications check (PLAN T9). CLI only. Fixture DB ordesk_chk_push_<random> is created and dropped here;
   the real DB is never opened. No session_start in this process (the tick must not need one). Sender is a stub: no network.
   HTTP scenario runs php -S against the fixture DB with a temp session dir (that server process owns its own sessions). */
if (PHP_SAPI !== 'cli') exit('CLI only');

$root = dirname(__DIR__, 2);
$H = getenv('ORDESK_DB_HOST') ?: 'localhost';
$U = getenv('ORDESK_DB_USER') ?: 'root';
$P = getenv('ORDESK_DB_PASS') ?: '';
$PORT = (int)(getenv('ORDESK_DB_PORT') ?: 3306);

$pass = 0; $fail = 0;
function t($name, $cond, $detail = '') {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS  $name\n"; } else { $fail++; echo "FAIL  $name" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}
function q($sql) { global $conn; return mysqli_query($conn, $sql); }
function col($sql) { $r = q($sql); $o = []; while ($r && ($x = mysqli_fetch_row($r))) $o[] = $x[0]; return $o; }
function one($sql) { $r = q($sql); $x = $r ? mysqli_fetch_assoc($r) : null; return $x; }
function act(array $u) {
    $_SESSION = ['user_id' => $u['id'], 'full_name' => $u['name'], 'email' => "u{$u['id']}@chk.test", 'role' => $u['role'], 'department' => $u['dept'], 'branch' => $u['branch'], 'sc_tag' => ''];
    ordesk_access_invalidate_cache();
}
function bc($id, $status, $branch) { q("INSERT INTO barcode_requests (id,request_no,branch,barcode_for_label,status,updated_at,received_at,pouch_id) VALUES ($id,'BR-$id','$branch','Label',  '$status',NOW(),NOW(),1)"); }
function ob($uid, $silent = 0) { return col("SELECT event_key FROM ordesk_push_outbox WHERE user_id=$uid AND silent=$silent AND event_key<>'BASELINE' ORDER BY id"); }
function raw_to_der($raw) {
    $r = ltrim(substr($raw, 0, 32), "\0"); $s = ltrim(substr($raw, 32), "\0");
    if ($r === '' || ord($r[0]) > 127) $r = "\0" . $r;
    if ($s === '' || ord($s[0]) > 127) $s = "\0" . $s;
    $b = "\x02" . chr(strlen($r)) . $r . "\x02" . chr(strlen($s)) . $s;
    return "\x30" . chr(strlen($b)) . $b;
}
function b64u_dec($s) { return base64_decode(strtr($s, '-_', '+/')); }
function http($port, $path, $method = 'GET', $body = null, $cookie = '', $json = false) {
    $ch = curl_init("http://127.0.0.1:$port$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => $method]);
    $h = [];
    if ($cookie !== '') $h[] = "Cookie: ORDESKSESSID=$cookie";
    if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, $json ? json_encode($body) : http_build_query($body)); if ($json) $h[] = 'Content-Type: application/json'; }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$code, (string)$res];
}
function rrmdir($d) { if (!is_dir($d)) return; foreach (scandir($d) as $f) if ($f !== '.' && $f !== '..') { $p = "$d/$f"; is_dir($p) ? rrmdir($p) : @unlink($p); } @rmdir($d); }

// Local XAMPP CLI has no openssl.cnf in its default search path; EC key generation needs it (test environment only).
if (!getenv('OPENSSL_CONF') && is_file(dirname(PHP_BINARY) . '/extras/openssl/openssl.cnf')) putenv('OPENSSL_CONF=' . dirname(PHP_BINARY) . '/extras/openssl/openssl.cnf');
$tmp = str_replace('\\', '/', realpath(sys_get_temp_dir())) . '/chk_push_' . bin2hex(random_bytes(4));
mkdir($tmp); mkdir("$tmp/sess");
$keys = null; // generated after helper load
define('ORDESK_PUSH_EXTRA_HOSTS', ['example.test']);
define('ORDESK_PUSH_SECRETS_FILE', "$tmp/secrets.php");

$db = 'ordesk_chk_push_' . bin2hex(random_bytes(4));
$admin = mysqli_connect($H, $U, $P, '', $PORT);
if (!$admin) exit("FAIL  cannot connect to MySQL\n");
$conn = null; $created = false; $server = null; $worker = null; $lk = null;

try {
    mysqli_query($admin, "CREATE DATABASE `$db` CHARACTER SET utf8mb4");
    $created = true;
    $conn = mysqli_connect($H, $U, $P, $db, $PORT);
    mysqli_report(MYSQLI_REPORT_OFF);
    $GLOBALS['conn'] = $conn;
    putenv("ORDESK_DB_NAME=$db"); putenv("ORDESK_DB_HOST=$H"); putenv("ORDESK_DB_USER=$U"); putenv("ORDESK_DB_PASS=$P"); putenv("ORDESK_DB_PORT=$PORT");

    q("CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE', branch VARCHAR(30) DEFAULT '', sc_tag VARCHAR(40) NULL)");
    q("CREATE TABLE barcode_requests (id INT PRIMARY KEY, request_no VARCHAR(30), branch VARCHAR(30), barcode_for_label VARCHAR(100), barcode_for_ref VARCHAR(100) NULL, status VARCHAR(30), updated_at DATETIME, received_at DATETIME NULL, pouch_id INT NULL)");
    q("CREATE TABLE pouch_receipts (id BIGINT PRIMARY KEY, pouch_id INT, receive_mode VARCHAR(20), received_at DATETIME, receiver_branch VARCHAR(30), verification_note TEXT)");
    q("CREATE TABLE pouches (id INT PRIMARY KEY, target_branch VARCHAR(30), status VARCHAR(30), archived_status VARCHAR(30))");
    q("CREATE TABLE pouch_dispatch_items (pouch_id INT, pouch_item_id INT, item_source VARCHAR(30), linked_request_no VARCHAR(30), quantity DECIMAL(10,2))");
    q("CREATE TABLE pouch_items (id INT PRIMARY KEY, pouch_id INT, barcode_request_id INT, quantity DECIMAL(10,2))");
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_697_barcode_installation_feedback.sql'));
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }

    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/push_notifications.php';
    require_once $root . '/helpers/live_notifications.php';
    $keys = ordesk_push_vapid_keys_generate();
    file_put_contents("$tmp/secrets.php", "<?php return " . var_export(['VAPID_PUBLIC' => $keys['public'], 'VAPID_PRIVATE_PEM' => $keys['private_pem'], 'VAPID_SUBJECT' => 'mailto:chk@example.test'], true) . ";\n");

    $u1 = ['id' => 1, 'name' => 'Stock One', 'role' => 'STOCK_CONTROL', 'dept' => 'STOCK CONTROL', 'branch' => ''];
    $u2 = ['id' => 2, 'name' => 'Branch One', 'role' => 'RETAIL', 'dept' => 'RETAIL', 'branch' => 'BR1'];
    $u3 = ['id' => 3, 'name' => 'Branch Two', 'role' => 'RETAIL', 'dept' => 'RETAIL', 'branch' => 'BR2'];
    foreach ([$u1, $u2, $u3] as $u) q("INSERT INTO users (id,full_name,email,department,role,status,branch) VALUES ({$u['id']},'{$u['name']}','u{$u['id']}@chk.test','{$u['dept']}','{$u['role']}','ACTIVE','{$u['branch']}')");

    // HTTP session users must exist and be ACTIVE: config/database.php runs pacc_enforce and would end the session otherwise.
    foreach ([11, 12, 13] as $hid) q("INSERT INTO users (id,full_name,email,department,role,status,branch) VALUES ($hid,'Http $hid','h$hid@chk.test','OPS','STAFF','ACTIVE','')");
    $P64 = str_repeat('B', 87); $A22 = str_repeat('A', 22);
    $ep = fn($n) => "https://push.example.test/send/$n";
    ordesk_push_ensure_schema($conn);
    foreach ([[1, 'devA'], [1, 'devB'], [2, 'devC'], [3, 'devD']] as [$uid, $n]) ordesk_push_subscribe($conn, $uid, $ep($n), $P64, $A22, 'chk');
    t('S0 fixture: 4 subscriptions stored', (int)one("SELECT COUNT(*) c FROM ordesk_push_subscriptions")['c'] === 4);
    t('S0 subscribe rejects http / IP / localhost endpoints', !ordesk_push_subscribe($conn, 1, 'http://push.example.test/x', $P64, $A22) && !ordesk_push_subscribe($conn, 1, 'https://127.0.0.1/x', $P64, $A22) && !ordesk_push_subscribe($conn, 1, 'https://localhost/x', $P64, $A22) && !ordesk_push_subscribe($conn, 1, 'https://evil.example.com/x', $P64, $A22) && !ordesk_push_subscribe($conn, 1, 'https://fcm.googleapis.com:8443/x', $P64, $A22));

    bc(1, 'NEW', 'BR1'); bc(2, 'NEEDS_CORRECTION', 'BR1'); bc(3, 'IN_TRANSIT', 'BR1');
    $sentLog = []; $codes = [];
    $sender = function (array $sub) use (&$sentLog, &$codes) { $sentLog[] = $sub; return $codes[basename($sub['endpoint'])] ?? 201; };

    /* ===== Scenario 1: worker tick ===== */
    $s = ordesk_push_tick($conn, $sender);
    t('S1 baseline tick: 3 users, 0 sends', $s['users'] === 3 && $s['sent'] === 0 && count($sentLog) === 0, json_encode($s));
    t('S1 baseline rows are all silent + BASELINE marker per user', (int)one("SELECT COUNT(*) c FROM ordesk_push_outbox WHERE silent=0")['c'] === 0 && (int)one("SELECT COUNT(DISTINCT user_id) c FROM ordesk_push_outbox WHERE event_key='BASELINE'")['c'] === 3);
    t('S1 $_SESSION === [] after tick', $_SESSION === []);

    q("UPDATE users SET status='INACTIVE' WHERE id=3");
    bc(5, 'NEW', 'BR1');                 // actionable for stock (u1)
    bc(6, 'NEEDS_CORRECTION', 'BR1');    // actionable for branch BR1 (u2)
    bc(7, 'IN_TRANSIT', 'BR1');          // view-only for u2: not actionable
    bc(8, 'NEW', 'BR1');                 // stock item that u1 has already read
    bc(9, 'NEEDS_CORRECTION', 'BR2');    // actionable for u3, but u3 is deactivated
    act($u1);
    $k8 = ordesk_live_event_key('STOCKREQ', 8, 'BARCODE_NEW', 'NEW', 'BARCODE');
    ordesk_live_mark_read($conn, 1, [$k8]);
    $snap = ordesk_live_user_snapshot($conn); $isRead = false;
    foreach ($snap['items'] as $it) if ($it['event_key'] === $k8 && $it['is_read']) $isRead = true;
    $_SESSION = [];
    t('S1 fixture: item 8 is read in u1 bell', $isRead);

    $s = ordesk_push_tick($conn, $sender);
    t('S1 tick 2: 2 users (u3 deactivated skipped), 2 new, 3 sends (u1 x2 devices + u2 x1)', $s['users'] === 2 && $s['new'] === 2 && $s['sent'] === 3, json_encode($s));
    $o1 = ob(1); $o2 = ob(2);
    t('S1 u1 got exactly the new stock item (not read item 8, not u2 items)', $o1 === [ordesk_live_event_key('STOCKREQ', 5, 'BARCODE_NEW', 'NEW', 'BARCODE')], json_encode($o1));
    t('S1 u2 got exactly the correction item (not the VIEW IN_TRANSIT item)', $o2 === [ordesk_live_event_key('STOCKREQ', 6, 'BARCODE_NEEDS_CORRECTION', 'NEEDS_CORRECTION', 'BARCODE')], json_encode($o2));
    t('S1 no cross-leak between roles', array_intersect($o1, $o2) === [] && count(ob(3)) === 0);
    $perDev = array_count_values(array_map(fn($x) => basename($x['endpoint']), $sentLog));
    t('S1 one send per device, none to u3 device', ($perDev['devA'] ?? 0) === 1 && ($perDev['devB'] ?? 0) === 1 && ($perDev['devC'] ?? 0) === 1 && !isset($perDev['devD']), json_encode($perDev));
    t('S1 $_SESSION === [] after two roles back to back', $_SESSION === []);

    $before = count($sentLog);
    $s = ordesk_push_tick($conn, $sender);
    t('S1 tick 3: nothing new, 0 sends', $s['new'] === 0 && $s['sent'] === 0 && count($sentLog) === $before, json_encode($s));

    bc(10, 'NEW', 'BR1'); bc(11, 'NEEDS_CORRECTION', 'BR1');
    $codes = ['devA' => 410, 'devB' => 201, 'devC' => 503];
    $s = ordesk_push_tick($conn, $sender);
    t('S1 tick 4 stats', $s['new'] === 2 && $s['sent'] === 3, json_encode($s));
    t('S1 stub 410 deletes that subscription only', (int)one("SELECT COUNT(*) c FROM ordesk_push_subscriptions WHERE endpoint_hash='" . hash('sha256', $ep('devA')) . "'")['c'] === 0 && (int)one("SELECT COUNT(*) c FROM ordesk_push_subscriptions WHERE endpoint_hash='" . hash('sha256', $ep('devB')) . "'")['c'] === 1);
    $b = one("SELECT fail_count, last_ok_at FROM ordesk_push_subscriptions WHERE endpoint_hash='" . hash('sha256', $ep('devB')) . "'");
    $c = one("SELECT fail_count FROM ordesk_push_subscriptions WHERE endpoint_hash='" . hash('sha256', $ep('devC')) . "'");
    t('S1 2xx sets last_ok_at/fail_count 0; 503 increments fail_count', (int)$b['fail_count'] === 0 && $b['last_ok_at'] !== null && (int)$c['fail_count'] === 1, json_encode([$b, $c]));

    // parity: push collector == bell collector (same calls as live_notifications.php ordesk_live_safe_snapshot)
    foreach ([$u1, $u2] as $u) {
        act($u);
        $mine = ordesk_live_user_snapshot($conn);
        $bell = ordesk_filter_notification_snapshot_for_access(ordesk_collect_live_notifications($conn, 120, []));
        $m = array_map(fn($i) => [$i['event_key'], $i['is_read'], $i['actionable']], $mine['items']); $bl = array_map(fn($i) => [$i['event_key'], $i['is_read'], $i['actionable']], $bell['items']);
        sort($m); sort($bl);
        t("S1 parity: user {$u['id']} snapshot == bell snapshot (" . count($m) . " items)", $m === $bl && count($m) > 0);
    }
    $_SESSION = [];

    // gap check (report only): barcode-feedback FOR_REVIEW item
    bc(30, 'RECEIVED', 'BR1');
    q("INSERT INTO barcode_feedback (request_id,pouch_id,receipt_id,branch,sent_qty,verified_qty,status) VALUES (30,1,1,'BR1',5,0,'FOR_REVIEW')");
    act($u1);
    $gs = ordesk_live_user_snapshot($conn); $bellHas = false;
    foreach ($gs['items'] as $it) if (($it['kind'] ?? '') === 'BARCODE_INSTALLATION' && ($it['status'] ?? '') === 'FOR_REVIEW') $bellHas = true;
    $_SESSION = [];
    ordesk_push_tick($conn, $sender);
    $pushHas = (int)one("SELECT COUNT(*) c FROM ordesk_push_outbox WHERE user_id=1 AND silent=0 AND url LIKE '%installation-feedback%'")['c'];
    echo "INFO  GAP-CHECK barcode-feedback FOR_REVIEW item: bell(u1 stock)=" . ($bellHas ? 'YES' : 'NO') . ", push outbox row=" . ($pushHas ? 'YES' : 'NO') . "\n";
    t('S1 gap check: push matches bell for barcode FOR_REVIEW item', $bellHas === ($pushHas > 0));

    /* ===== Scenario 2: endpoints over HTTP (php -S, fixture DB, temp sessions) ===== */
    $php = PHP_BINARY; $port = random_int(20000, 40000);
    $env = array_merge(getenv(), ['ORDESK_DB_NAME' => $db, 'ORDESK_FORCE_SECURE_COOKIES' => '0']);
    file_put_contents("$tmp/hosts.php", "<?php define('ORDESK_PUSH_EXTRA_HOSTS', ['example.test']);\n");
    $server = proc_open([$php, '-d', 'auto_prepend_file="' . "$tmp/hosts.php" . '"', '-d', 'session.save_path="' . "$tmp/sess" . '"', '-S', "127.0.0.1:$port", '-t', $root], [0 => ['pipe', 'r'], 1 => ['file', "$tmp/srv.log", 'w'], 2 => ['file', "$tmp/srv.err", 'w']], $sp, $root, $env);
    $up = false;
    for ($i = 0; $i < 50 && !$up; $i++) { $f = @fsockopen('127.0.0.1', $port, $en, $es, 0.2); if ($f) { fclose($f); $up = true; } else usleep(100000); }
    t('S2 php -S started', $up);
    $mkSess = function ($data) use ($tmp) { $id = bin2hex(random_bytes(13)); file_put_contents("$tmp/sess/sess_$id", $data); return $id; };
    $csrf = 'tok' . bin2hex(random_bytes(8));
    $sessB = $mkSess('user_id|i:12;csrf_token|s:' . strlen($csrf) . ':"' . $csrf . '";');
    $sessA = $mkSess('user_id|i:11;csrf_token|s:' . strlen($csrf) . ':"' . $csrf . '";');
    $sessAct = $mkSess('user_id|i:13;csrf_token|s:' . strlen($csrf) . ':"' . $csrf . '";ordesk_admin_actor|a:1:{s:7:"user_id";i:1;}');
    $E = $ep('http1'); $A = str_repeat('Z', 24);
    $f = ['csrf_token' => $csrf, 'action' => 'subscribe', 'endpoint' => $E, 'p256dh' => $P64, 'auth' => $A];
    $eh = hash('sha256', $E);

    [$c] = http($port, '/push_subscribe.php', 'POST', $f);
    t('S2 subscribe without session -> 401', $c === 401, "got $c");
    [$c] = http($port, '/push_subscribe.php', 'POST', ['csrf_token' => 'bad'] + $f, $sessA);
    t('S2 subscribe bad CSRF -> 403', $c === 403, "got $c");
    [$c] = http($port, '/push_subscribe.php', 'POST', $f, $sessAct);
    t('S2 subscribe acting-as -> 403 and no row created', $c === 403 && (int)one("SELECT COUNT(*) c FROM ordesk_push_subscriptions WHERE endpoint_hash='$eh'")['c'] === 0, "got $c");
    [$c] = http($port, '/push_subscribe.php', 'POST', $f, $sessA);
    $row = one("SELECT user_id,last_outbox_id FROM ordesk_push_subscriptions WHERE endpoint_hash='$eh'");
    t('S2 valid subscribe -> 200, row for user 11', $c === 200 && (int)$row['user_id'] === 11, "got $c " . json_encode($row));
    q("INSERT INTO ordesk_push_outbox (user_id,event_key,title,body,url,silent) VALUES (12,'OLD1','t','b','u',0),(12,'OLD2','t','b','u',0)");
    $max = (int)one("SELECT MAX(id) m FROM ordesk_push_outbox WHERE user_id=12")['m'];
    [$c] = http($port, '/push_subscribe.php', 'POST', $f, $sessB);
    $row = one("SELECT user_id,last_outbox_id FROM ordesk_push_subscriptions WHERE endpoint_hash='$eh'");
    t('S2 re-subscribe re-points to user 12 with cursor = MAX(outbox)', $c === 200 && (int)$row['user_id'] === 12 && (int)$row['last_outbox_id'] === $max && $max > 0, "got $c " . json_encode($row) . " max=$max");

    [$c, $body] = http($port, '/push_inbox.php', 'POST', ['endpoint' => $E, 'auth' => 'wrong-auth-key-xxxxxxxx'], '', true);
    t('S2 inbox wrong auth -> 403 empty body', $c === 403 && $body === '', "got $c len " . strlen($body));
    [$c, $body] = http($port, '/push_inbox.php', 'POST', ['endpoint' => $E, 'auth' => $A], '', true);
    t('S2 inbox right auth, nothing past cursor -> empty items', $c === 200 && json_decode($body, true)['items'] === [], "got $c $body");
    q("INSERT INTO ordesk_push_outbox (user_id,event_key,title,body,url,silent) VALUES (12,'NEW1','t1','b','u1',0),(12,'SIL','t','b','u',1),(12,'NEW2','t2','b','u2',0)");
    [$c, $body] = http($port, '/push_inbox.php', 'POST', ['endpoint' => $E, 'auth' => $A], '', true);
    $items = json_decode($body, true)['items'] ?? null;
    t('S2 inbox right auth -> the 2 non-silent new rows, silent skipped', $c === 200 && is_array($items) && array_column($items, 'event_key') === ['NEW1', 'NEW2'], "got $c $body");
    [$c, $body] = http($port, '/push_inbox.php', 'POST', ['endpoint' => $E, 'auth' => $A], '', true);
    t('S2 inbox 2nd call is empty (cursor advanced)', $c === 200 && json_decode($body, true)['items'] === [], "got $c $body");
    [$c] = http($port, '/push_worker.php', 'GET');
    t('S2 push_worker.php over HTTP -> 404', $c === 404, "got $c");

    /* ===== Scenario 3: VAPID JWT + worker lock ===== */
    $jwt = ordesk_push_vapid_jwt('https://fcm.example.test:8443/send/abc');
    $parts = explode('.', $jwt);
    t('S3 JWT has 3 parts, 64-byte raw signature', count($parts) === 3 && strlen(b64u_dec($parts[2])) === 64);
    $pub = openssl_pkey_get_details(openssl_pkey_get_private($keys['private_pem']))['key'];
    $der = raw_to_der(b64u_dec($parts[2]));
    t('S3 JWT verifies with openssl_verify (raw -> DER)', openssl_verify($parts[0] . '.' . $parts[1], $der, $pub, OPENSSL_ALGO_SHA256) === 1);
    t('S3 tampered payload does not verify', openssl_verify($parts[0] . '.' . $parts[1] . 'x', $der, $pub, OPENSSL_ALGO_SHA256) !== 1);
    $pl = json_decode(b64u_dec($parts[1]), true); $hd = json_decode(b64u_dec($parts[0]), true);
    t('S3 JWT alg ES256, aud = origin incl. port, sub from config', ($hd['alg'] ?? '') === 'ES256' && ($pl['aud'] ?? '') === 'https://fcm.example.test:8443' && ($pl['sub'] ?? '') === 'mailto:chk@example.test', json_encode($pl));
    t('S3 JWT exp in the future and <= 24h', ($pl['exp'] ?? 0) > time() && ($pl['exp'] ?? 0) <= time() + 86400);
    t('S3 VAPID public key is a 65-byte uncompressed point', strlen(b64u_dec($keys['public'])) === 65 && b64u_dec($keys['public'])[0] === "\x04");

    file_put_contents("$tmp/prep.php", "<?php define('ORDESK_PUSH_EXTRA_HOSTS', ['example.test']);
define('ORDESK_PUSH_SECRETS_FILE', " . var_export("$tmp/secrets.php", true) . ");\n");
    $lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ordesk_push_worker.lock';
    $lk = fopen($lockFile, 'c');
    $held = $lk && flock($lk, LOCK_EX | LOCK_NB);
    t('S3 fixture: test process holds the worker lock', $held);
    $wcmd = [$php, '-d', 'auto_prepend_file="' . "$tmp/prep.php" . '"', $root . '/push_worker.php'];
    $t0 = microtime(true);
    $worker = proc_open($wcmd, [0 => ['pipe', 'r'], 1 => ['file', "$tmp/w1.log", 'w'], 2 => ['file', "$tmp/w1.err", 'w']], $wp, $root, $env);
    $exit = null;
    for ($i = 0; $i < 60; $i++) { $st = proc_get_status($worker); if (!$st['running']) { $exit = $st['exitcode']; break; } usleep(100000); }
    $dt = microtime(true) - $t0;
    t('S3 second worker while lock held exits immediately (code 0, < 6 s)', $exit === 0 && $dt < 6, "exit=" . var_export($exit, true) . " t=" . round($dt, 1));
    if ($exit === null) proc_terminate($worker);
    proc_close($worker);
    flock($lk, LOCK_UN); fclose($lk); $lk = null;
    $worker = proc_open($wcmd, [0 => ['pipe', 'r'], 1 => ['file', "$tmp/w2.log", 'w'], 2 => ['file', "$tmp/w2.err", 'w']], $wp, $root, $env);
    sleep(4);
    $st = proc_get_status($worker);
    t('S3 control: worker with the lock free keeps running (proves config + lock path are real)', $st['running'] === true, 'stderr: ' . substr((string)@file_get_contents("$tmp/w2.err"), 0, 200));
    proc_terminate($worker); proc_close($worker); $worker = null;
} catch (Throwable $e) {
    t('UNEXPECTED exception', false, $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if (is_resource($worker)) { proc_terminate($worker); proc_close($worker); }
    if (is_resource($lk)) { flock($lk, LOCK_UN); fclose($lk); }
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    if ($conn) mysqli_close($conn);
    if ($created) mysqli_query($admin, "DROP DATABASE IF EXISTS `$db`");
    $gone = $created ? !mysqli_fetch_row(mysqli_query($admin, "SHOW DATABASES LIKE '$db'")) : true;
    usleep(300000); rrmdir($tmp);
    t('Cleanup: fixture DB dropped and temp dir removed', $gone && !is_dir($tmp));
}
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
