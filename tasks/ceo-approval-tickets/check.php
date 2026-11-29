<?php
/* V2.970 CEO Approvals check (PLAN T7). CLI only. Fixture DB ordesk_chk_ceo_<random> is created and dropped here;
   the real DB is never opened. Uploads run through php-cgi because move_uploaded_file() only accepts files PHP
   itself received in a multipart request. Any file written under private_storage/ceo_approvals is removed at the end. */

$root = dirname(__DIR__, 2);
$H = getenv('ORDESK_DB_HOST') ?: 'localhost';
$U = getenv('ORDESK_DB_USER') ?: 'root';
$P = getenv('ORDESK_DB_PASS') ?: '';
$PORT = (int)(getenv('ORDESK_DB_PORT') ?: 3306);

/* ---------- worker mode (child process: php-cgi for uploads, php-cli for CSRF) ---------- */
if (getenv('CHK_JOB') !== false) {
    $job = json_decode(getenv('CHK_JOB'), true);
    $_SESSION = $job['session'];
    if ($job['call'] === 'csrf') {
        require_once $root . '/helpers/security.php';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $job['post'];
        require_csrf_for_post();
        echo 'CSRF_PASSED';
        exit;
    }
    $conn = mysqli_connect($H, $U, $P, $job['db'], $PORT);
    $GLOBALS['conn'] = $conn;
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/ceo_approvals.php';
    try {
        if ($job['call'] === 'create') $out = ['ok' => true, 'id' => ca_create($conn, ca_actor(), $_POST, $_FILES['file'] ?? null)];
        else { ap_store_files($_FILES['file'] ?? null, false); $out = ['ok' => true]; } // Accounting default whitelist
    } catch (InvalidArgumentException $e) {
        $out = ['ok' => false, 'kind' => 'user', 'msg' => $e->getMessage()];
    } catch (Throwable $e) {
        $out = ['ok' => false, 'kind' => get_class($e), 'msg' => $e->getMessage()];
    }
    echo "\n@@" . json_encode($out) . "@@";
    exit;
}

if (PHP_SAPI !== 'cli') exit('CLI only');

$pass = 0; $fail = 0;
function t($name, $cond, $detail = '') {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS  $name\n"; } else { $fail++; echo "FAIL  $name" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}
/** User-safe message when the call throws InvalidArgumentException, else null (or 'OTHER:...' for other errors). */
function rejected(callable $fn) {
    try { $fn(); return null; }
    catch (InvalidArgumentException $e) { return $e->getMessage(); }
    catch (Throwable $e) { return 'OTHER:' . get_class($e) . ':' . $e->getMessage(); }
}
function actor(array $u, array $extra = []) {
    $_SESSION = ['user_id' => $u['id'], 'email' => $u['email'], 'full_name' => $u['name'], 'role' => $u['role'], 'department' => $u['dept'], 'branch' => $u['branch'] ?? ''] + $extra;
    unset($GLOBALS['ordesk_module_access_cache']);
    return ca_actor();
}
function run_child($exe, array $job, $body = null, $ctype = '') {
    $env = array_merge(getenv(), ['CHK_JOB' => json_encode($job), 'REDIRECT_STATUS' => '1', 'SCRIPT_FILENAME' => __FILE__]);
    if ($body !== null) $env += ['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => $ctype, 'CONTENT_LENGTH' => (string)strlen($body)];
    $args = (basename($exe) === 'php.exe' || basename($exe) === 'php') ? [$exe, __FILE__] : [$exe, '-q', __FILE__];
    $p = proc_open($args, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($p)) return '';
    fwrite($pipes[0], (string)$body); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    proc_close($p);
    return $out;
}
/** create / apstore through php-cgi with a real multipart upload (field "file"). $file = [name, content] or null. */
function cgi_call($cgi, $db, array $user, $call, array $fields, $file) {
    $b = 'chk' . bin2hex(random_bytes(8)); $body = '';
    foreach ($fields as $k => $v) $body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
    if ($file) $body .= "--$b\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{$file[0]}\"\r\nContent-Type: application/octet-stream\r\n\r\n{$file[1]}\r\n";
    $body .= "--$b--\r\n";
    $out = run_child($cgi, ['call' => $call, 'db' => $db, 'session' => ['user_id' => $user['id'], 'email' => $user['email'], 'full_name' => $user['name'], 'role' => $user['role'], 'department' => $user['dept'], 'branch' => $user['branch'] ?? '']], $body, "multipart/form-data; boundary=$b");
    return preg_match('/@@(.*)@@/s', $out, $m) ? json_decode($m[1], true) : ['ok' => false, 'kind' => 'noreply', 'msg' => substr($out, 0, 300)];
}
function zip_bytes($entry) {
    $f = tempnam(sys_get_temp_dir(), 'chkz'); $z = new ZipArchive();
    $z->open($f, ZipArchive::OVERWRITE | ZipArchive::CREATE); $z->addFromString('[Content_Types].xml', '<Types/>'); $z->addFromString($entry, '<x/>'); $z->close();
    $c = file_get_contents($f); unlink($f);
    return $c;
}
function files_under($dir) {
    $out = [];
    if (!is_dir($dir)) return $out;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) $out[] = $f->getPathname();
    return $out;
}

$PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
$store = "$root/private_storage/ceo_approvals";
$filesBefore = files_under($store);
$db = 'ordesk_chk_ceo_' . bin2hex(random_bytes(4));
$admin = mysqli_connect($H, $U, $P, '', $PORT);
if (!$admin) exit("FAIL  cannot connect to MySQL\n");
$conn = null; $created = false; $mkdirs = [];
$year = date('Y'); $month = date('m');
foreach (["private_storage/ceo_approvals", "private_storage/ceo_approvals/$year", "private_storage/ceo_approvals/$year/$month"] as $d) if (!is_dir("$root/$d")) $mkdirs[] = "$root/$d";
$mkdirs = array_reverse($mkdirs);

try {
    mysqli_query($admin, "CREATE DATABASE `$db` CHARACTER SET utf8mb4");
    $created = true;
    $conn = mysqli_connect($H, $U, $P, $db, $PORT);
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_970_ceo_approvals.sql'));
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_979_ceo_budget_amount.sql')); // V2.979 budget column
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    mysqli_query($conn, "CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE', sc_tag VARCHAR(40) NULL)");
    $mk = function ($id, $role, $dept) { return ['id' => $id, 'email' => "u$id@chk.test", 'name' => "User $id", 'role' => $role, 'dept' => $dept, 'branch' => '']; };
    $mis = $mk(1, 'STAFF', 'MIS'); $billing = $mk(2, 'STAFF', 'BILLING'); $adminOff = $mk(3, 'STAFF', 'ADMIN OFFICE');
    $audit = $mk(4, 'STAFF', 'AUDIT'); $ceo = $mk(5, 'CEO', ''); $sysAdmin = $mk(6, 'ADMIN', 'MIS');
    foreach ([$mis, $billing, $adminOff, $audit, $ceo, $sysAdmin] as $u) {
        mysqli_query($conn, sprintf("INSERT INTO users (id,full_name,email,department,role) VALUES (%d,'%s','%s','%s','%s')", $u['id'], $u['name'], $u['email'], $u['dept'], $u['role']));
    }
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/security.php';
    require_once $root . '/helpers/ceo_approvals.php';
    require_once $root . '/helpers/live_notifications.php';
    $GLOBALS['conn'] = $conn; // ordesk_access_db() and notifications read the global: fixture only.
    $cgi = 'C:\xampp\php\php-cgi.exe';
    $cli = PHP_BINARY;
    if (!is_file($cgi)) { t('php-cgi available for multipart uploads', false, $cgi); throw new RuntimeException('no php-cgi'); }
    t('fixture has all 4 CEO tables (ca_ready)', ca_ready($conn));
    $form = ['description' => 'Approve the new server purchase.', 'priority' => 'URGENT', 'priority_reason' => 'Old server is failing',
        'date_needed' => date('Y-m-d', strtotime('+7 days')), 'involved_1' => 'ADMIN OFFICE', 'involved_2' => 'BILLING'];

    echo "== Scenario 1: submit ==\n";
    $a = actor($mis);
    t('1 MIS STAFF can_request true', $a['can_request'] === true);
    $m = rejected(fn() => ca_create($conn, $a, ['date_needed' => ''] + $form, null));
    t('1 Urgent without date rejected', $m === 'High and Urgent requests need a Date Needed.', (string)$m);
    t('1 nothing saved by rejected Urgent', (int)ap_rows($conn, 'SELECT COUNT(*) c FROM ceo_approvals')[0]['c'] === 0);
    $r = cgi_call($cgi, $db, $mis, 'create', $form + ['requester_name' => 'Evil Name', 'requester_department' => 'ACCOUNTING', 'name' => 'Evil Name', 'department' => 'ACCOUNTING'], ['plan.pdf', $PDF]);
    t('1 Urgent with date+reason+PDF, involved ADMIN OFFICE + BILLING accepted', !empty($r['ok']), json_encode($r));
    $id1 = (int)($r['id'] ?? 0);
    $row = ca_get($conn, $id1);
    t('1 number CEO-0001, status PENDING', $row && $row['approval_no'] === 'CEO-0001' && $row['status'] === 'PENDING', json_encode($row));
    t('1 posted name/department ignored (session values stored)', $row && $row['requester_name'] === 'User 1' && $row['requester_department'] === 'MIS' && $row['requester_group'] === 'MANPOWER PLANNING', $row ? "{$row['requester_name']}/{$row['requester_department']}/{$row['requester_group']}" : '');
    t('1 two OPEN involved rows ADMIN OFFICE, BILLING; PDF under private_storage/ceo_approvals', $row && array_column($row['involved'], 'department') === ['ADMIN OFFICE', 'BILLING'] && strpos((string)$row['file_path'], 'private_storage/ceo_approvals/') === 0 && is_file("$root/{$row['file_path']}"));
    $id2 = ca_create($conn, $a, $form, null);
    t('1 second submit numbered CEO-0002', ca_get($conn, $id2)['approval_no'] === 'CEO-0002');
    // V2.979 budget + section key
    t('1 no budget ticked = NULL budget stored', ca_get($conn, $id2)['budget_amount'] === null);
    $idB = ca_create($conn, $a, $form + ['has_budget' => '1', 'budget_amount' => '₱ 25,000.5'], null);
    t('1 budget "₱ 25,000.5" stored as 25000.50', ca_get($conn, $idB)['budget_amount'] === '25000.50');
    foreach (['', '0', '-5', 'abc', '12.345', '1234567890'] as $bad) {
        $m = rejected(fn() => ca_create($conn, $a, $form + ['has_budget' => '1', 'budget_amount' => $bad], null));
        t('1 bad budget "' . $bad . '" rejected', $m === 'Enter the budget in pesos, for example 25000 or 25000.50.', (string)$m);
    }
    t('1 budget typed but box not ticked is ignored', ca_get($conn, ca_create($conn, $a, $form + ['budget_amount' => '500'], null))['budget_amount'] === null);
    t('1 section key: Stock = Ocampos SM, Retail branch, plain dept', ca_section_key(['requester_department' => 'STOCK MANAGEMENT', 'requester_sc_tag' => 'SC1']) === 'OCAMPOS SM' && ca_section_key(['requester_department' => 'RETAIL', 'requester_branch' => 'omoa']) === 'OMOA' && ca_section_key(['requester_department' => 'MIS']) === 'MIS');
    t('1 Billing ca_can_view false while PENDING', ca_can_view(ca_get($conn, $id1), actor($billing)) === false);
    $n = (int)ap_rows($conn, 'SELECT COUNT(*) c FROM ceo_approvals')[0]['c'];
    $after = count(files_under($store));
    $r = cgi_call($cgi, $db, $mis, 'create', $form, ['evil.exe', "MZ\x90\x00 fake exe"]);
    t('1 .exe rejected with user-safe message', empty($r['ok']) && ($r['kind'] ?? '') === 'user', json_encode($r));
    $r = cgi_call($cgi, $db, $mis, 'create', $form, ['big.pdf', $PDF . str_repeat('A', 11 * 1024 * 1024)]);
    t('1 11 MB file rejected with user-safe message about the file', empty($r['ok']) && ($r['kind'] ?? '') === 'user' && stripos((string)$r['msg'], 'description') === false, json_encode($r));
    t('1 rejected uploads saved no row and no file', (int)ap_rows($conn, 'SELECT COUNT(*) c FROM ceo_approvals')[0]['c'] === $n && count(files_under($store)) === $after);

    echo "== Scenario 2: CEO decision ==\n";
    $a = actor($ceo);
    t('2 raw CEO ca_can_decide true', ca_can_decide($a) === true);
    $e = rejected(fn() => ca_decide($conn, $a, $id1, 'APPROVE', 'Go ahead'));
    t('2 CEO approves with comment', $e === null && ca_get($conn, $id1)['status'] === 'APPROVED' && ca_get($conn, $id1)['ceo_comment'] === 'Go ahead', (string)$e);
    // Reads the live feed for whoever is in $_SESSION right now (arrow fn would freeze a stale $feed).
    $has = function ($kind, $status = null) use ($conn, $id1) {
        $feed = ordesk_collect_live_notifications($conn, 120);
        return count(array_filter($feed['items'], fn($i) => $i['module'] === 'CEO_APPROVALS' && $i['record_id'] === $id1 && $i['kind'] === $kind && ($status === null || $i['status'] === $status)));
    };
    actor($mis); $feed = ordesk_collect_live_notifications($conn, 120);
    t('2 requester section (MIS) sees CEO_UPDATE APPROVED event', $has('CEO_UPDATE', 'APPROVED') === 1);
    actor($billing); $feed = ordesk_collect_live_notifications($conn, 120);
    t('2 Billing gets CEO_ACT (To Act) event', $has('CEO_ACT') === 1 && ca_can_act(ca_get($conn, $id1), ca_actor()) === true);
    actor($adminOff); $feed = ordesk_collect_live_notifications($conn, 120);
    t('2 Admin Office gets CEO_ACT (To Act) event', $has('CEO_ACT') === 1 && ca_can_act(ca_get($conn, $id1), ca_actor()) === true);
    $e = rejected(fn() => ca_mark_done($conn, actor($billing), $id1, 'Budget booked'));
    $st = array_column(ca_get($conn, $id1)['involved'], 'status', 'department');
    t('2 Billing marks Done; Admin Office stays OPEN', $e === null && $st === ['ADMIN OFFICE' => 'OPEN', 'BILLING' => 'DONE'], (string)$e . json_encode($st));
    $m = rejected(fn() => ca_decide($conn, actor($ceo), $id1, 'APPROVE', 'again'));
    t('2 second approve on same id fails safely', $m === CA_STALE && ca_get($conn, $id1)['status'] === 'APPROVED', (string)$m);
    $rows = ap_exec($conn, 'UPDATE ceo_approvals SET status=? WHERE id=? AND status=?', 'sis', 'APPROVED', $id1, 'PENDING');
    t('2 guarded UPDATE ... WHERE status=PENDING affects 0 rows', $rows === 0, (string)$rows);
    $acts = array_column(ca_logs($conn, $id1), 'action');
    t('2 logs CREATE, APPROVED, DONE only (no log for the failed approve)', $acts === ['CREATE', 'APPROVED', 'DONE'], implode(',', $acts));

    echo "== Scenario 3: security ==\n";
    $a = actor($audit);
    $row1 = ca_get($conn, $id1);
    t('3 AUDIT user ca_can_view false on request', ca_can_view($row1, $a) === false);
    $rel = (string)$row1['file_path'];
    // ceo_approval_file.php gate (line 16) is ca_can_view + stored-path prefix; the endpoint itself needs the real DB config, so it is not included here.
    t('3 AUDIT blocked from file (ca_can_view false); stored path valid for the real owner', ca_can_view($row1, $a) === false && ca_can_view($row1, actor($mis)) === true && strpos($rel, 'private_storage/ceo_approvals/') === 0);
    $a = actor($ceo, ['ordesk_admin_mode' => 1, 'ordesk_admin_actor' => ['user_id' => 6, 'email' => $sysAdmin['email']]]);
    t('3 Admin mode acting as CEO: ca_can_decide false', ca_can_decide($a) === false && $a['is_admin_mode'] === true);
    $m = rejected(fn() => ca_decide($conn, $a, $id2, 'APPROVE', 'x'));
    t('3 Admin-mode decide throws, request stays PENDING', $m === 'Only the CEO can decide on requests.' && ca_get($conn, $id2)['status'] === 'PENDING', (string)$m);
    $a = actor($mis, ['ordesk_admin_mode' => 1, 'ordesk_admin_actor' => ['user_id' => 6, 'email' => $sysAdmin['email']]]);
    t('3 Admin-mode session: ca_actor can_request false', $a['can_request'] === false && $a['is_admin_mode'] === true);
    $n = (int)ap_rows($conn, 'SELECT COUNT(*) c FROM ceo_approvals')[0]['c'];
    $m = rejected(fn() => ca_create($conn, $a, $form, null));
    t('3 Admin-mode ca_create throws, no row added', $m === 'Your account cannot submit CEO approval requests.' && (int)ap_rows($conn, 'SELECT COUNT(*) c FROM ceo_approvals')[0]['c'] === $n, (string)$m);
    $resp = run_child($cli, ['call' => 'csrf', 'session' => ['csrf_token' => 'tok'], 'post' => []]);
    t('3 CSRF: POST without csrf_token rejected', strpos($resp, 'Invalid security token') !== false && strpos($resp, 'CSRF_PASSED') === false, $resp);
    $resp = run_child($cli, ['call' => 'csrf', 'session' => ['csrf_token' => 'tok'], 'post' => ['csrf_token' => 'tok']]);
    t('3 CSRF: POST with valid token passes', strpos($resp, 'CSRF_PASSED') !== false, $resp);
    foreach (['docx' => ['plan.docx', zip_bytes('word/document.xml')], 'pptx' => ['deck.pptx', zip_bytes('ppt/presentation.xml')]] as $ext => $f) {
        $r = cgi_call($cgi, $db, $mis, 'apstore', [], $f);
        t("3 Accounting ap_store_files default rejects .$ext", empty($r['ok']) && ($r['kind'] ?? '') === 'user' && $r['msg'] === 'Files must be PDF, JPG or PNG.', json_encode($r));
    }
} catch (Throwable $e) {
    t('check script ran without exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    // Remove every file this run added under private_storage/ceo_approvals, then empty dirs it created, then drop the fixture DB.
    foreach (array_diff(files_under($store), $filesBefore) as $f) @unlink($f);
    foreach ($mkdirs as $d) @rmdir($d);
    if ($created) mysqli_query($admin, "DROP DATABASE `$db`");
    $left = mysqli_query($admin, "SHOW DATABASES LIKE '$db'");
    echo ($left && mysqli_num_rows($left) === 0 ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n");
    echo (count(files_under($store)) === count($filesBefore) ? "No files left in private_storage/ceo_approvals\n" : "WARNING files left in private_storage/ceo_approvals\n");
    echo "\n$pass passed, $fail failed\n";
    exit($fail ? 1 : 0);
}
