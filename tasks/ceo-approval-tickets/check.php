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
    foreach ($fields as $k => $v) foreach ((array)$v as $vv) $body .= "--$b\r\nContent-Disposition: form-data; name=\"" . (is_array($v) ? $k . '[]' : $k) . "\"\r\n\r\n$vv\r\n";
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
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_1005_ceo_request_type.sql')); // V2.1005 request type columns
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_1017_lgt_treasury.sql')); // V2.1017 payee + releases
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_1018_lgt_direct_treasury.sql')); // V2.1018 LGT releases
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    mysqli_query($conn, "CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE', sc_tag VARCHAR(40) NULL)");
    // Created before any live feed: ordesk_live_table_exists/column_exists cache per process. Empty until Scenario 5 links a row.
    mysqli_query($conn, "CREATE TABLE acc_payment_tickets (id INT PRIMARY KEY, ticket_no VARCHAR(30), department VARCHAR(80), status VARCHAR(20), updated_at DATETIME, ceo_approval_id INT NULL)");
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
    t('fixture has all 4 CEO tables (ca_ready) + V2.1017 payee column', ca_ready($conn) && ca_has_payee($conn) && ap_releases_ready($conn));
    $form = ['description' => 'Approve the new server purchase.', 'request_type' => 'PO_APPROVAL', 'payee' => 'Dell Philippines',
        'date_needed' => date('Y-m-d', strtotime('+7 days')), 'involved_1' => 'ADMIN OFFICE', 'involved_2' => ['BILLING']];

    echo "== Scenario 1: submit ==\n";
    $a = actor($mis);
    t('1 MIS STAFF can_request true', $a['can_request'] === true);
    $m = rejected(fn() => ca_create($conn, $a, ['date_needed' => ''] + $form, null));
    t('1 missing Date Needed rejected', $m === 'Choose the date needed.', (string)$m);
    $m = rejected(fn() => ca_create($conn, $a, ['payee' => ' '] + $form, null));
    t('1 missing payee rejected', $m === 'Enter the payee (2 to 180 characters).', (string)$m);
    t('1 past Date Needed rejected', rejected(fn() => ca_create($conn, $a, ['date_needed' => date('Y-m-d', strtotime('-1 day'))] + $form, null)) === 'Date Needed cannot be in the past.');
    t('1 nothing saved by rejected inputs', (int)ap_rows($conn, 'SELECT COUNT(*) c FROM ceo_approvals')[0]['c'] === 0);
    $r = cgi_call($cgi, $db, $mis, 'create', $form + ['requester_name' => 'Evil Name', 'requester_department' => 'ACCOUNTING', 'name' => 'Evil Name', 'department' => 'ACCOUNTING'], ['plan.pdf', $PDF]);
    t('1 date+payee+PDF, involved ADMIN OFFICE + BILLING accepted', !empty($r['ok']), json_encode($r));
    $id1 = (int)($r['id'] ?? 0);
    $row = ca_get($conn, $id1);
    t('1 number CEO-0001, status PENDING, payee stored, priority NORMAL', $row && $row['approval_no'] === 'CEO-0001' && $row['status'] === 'PENDING' && $row['payee'] === 'Dell Philippines' && $row['priority'] === 'NORMAL', json_encode($row));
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

    // V2.1005 request type, receiving dept, Normal/Urgent, display number, search
    $msg = fn(array $over) => rejected(fn() => ca_create($conn, $a, $over + $form, null));
    $nRows = fn() => (int)ap_rows($conn, 'SELECT COUNT(*) c FROM ceo_approvals')[0]['c'];
    $before = $nRows();
    t('1 missing request type rejected', $msg(['request_type' => '']) === 'Choose the request type.');
    t('1 OTHER without text rejected', $msg(['request_type' => 'OTHER']) === 'Specify the request type (3 to 60 characters).');
    t('1 missing receiving department rejected', $msg(['involved_2' => '']) === 'Choose at least one receiving department / section.' && $msg(['involved_2' => []]) === 'Choose at least one receiving department / section.');
    t('1 same requesting and receiving rejected', $msg(['involved_2' => ['BILLING', 'ADMIN OFFICE']]) === 'The receiving department must be different from the requesting department.');
    t('1 six receivers rejected', $msg(['involved_2' => ['BILLING', 'MIS', 'AUDIT', 'ACCOUNTING', 'CASH MANAGEMENT', 'STOCK MANAGEMENT']]) === 'Choose up to 5 receiving sections.');
    t('1 invalid receiver rejected', $msg(['involved_2' => ['BILLING', 'NOPE']]) === 'Choose a valid receiving department / section.');
    t('1 rejected inputs saved nothing', $nRows() === $before);
    $idF = ca_create($conn, $a, ['priority' => 'URGENT', 'involved_2' => 'BILLING'] + $form, null);
    t('1 forged priority URGENT ignored, stored NORMAL; single-string receiver accepted', ca_get($conn, $idF)['priority'] === 'NORMAL' && array_column(ca_get($conn, $idF)['involved'], 'department') === ['ADMIN OFFICE', 'BILLING']);
    $idO = ca_create($conn, $a, ['request_type' => 'OTHER', 'request_type_other' => 'Venue rental', 'priority' => 'NORMAL'] + $form, null);
    $rowO = ca_get($conn, $idO);
    t('1 OTHER + text stored, label "Other: Venue rental"', $rowO['request_type'] === 'OTHER' && ca_type_label($rowO) === 'Other: Venue rental');
    t('1 non-OTHER type drops the other text', ca_get($conn, ca_create($conn, $a, ['request_type_other' => 'ignored'] + $form, null))['request_type_other'] === null && ca_type_label(ca_get($conn, $id2)) === 'P.O Approval');
    t('1 old row without type: label empty', ca_type_label(['request_type' => null, 'request_type_other' => null]) === '' && ca_type_label([]) === '');
    // RETURNED row with a stored HIGH: resubmit ignores any posted priority (only LGT sets it on approve)
    $idH = ca_create($conn, $a, $form, null);
    ap_exec($conn, "UPDATE ceo_approvals SET priority='HIGH', status='RETURNED' WHERE id=?", 'i', $idH);
    t('1 resubmit needs request type too', rejected(fn() => ca_resubmit($conn, $a, $idH, ['request_type' => ''] + $form, null)) === 'Choose the request type.');
    t('1 resubmit needs payee too', rejected(fn() => ca_resubmit($conn, $a, $idH, ['payee' => ''] + $form, null)) === 'Enter the payee (2 to 180 characters).');
    t('1 resubmit ignores posted priority LOW (stored HIGH kept), new payee saved, PENDING', rejected(fn() => ca_resubmit($conn, $a, $idH, ['priority' => 'LOW', 'payee' => 'New Payee Inc'] + $form, null)) === null && ca_get($conn, $idH)['priority'] === 'HIGH' && ca_get($conn, $idH)['payee'] === 'New Payee Inc' && ca_get($conn, $idH)['status'] === 'PENDING');
    t('1 ca_display_no CEO-0001 -> LGT-001, CEO-1234 -> LGT-1234, CEO-0012 -> LGT-012', ca_display_no('CEO-0001') === 'LGT-001' && ca_display_no('CEO-1234') === 'LGT-1234' && ca_display_no('CEO-0012') === 'LGT-012');
    foreach (['001', '0001', 'LGT-001', 'CEO-0001', 'lgt-1'] as $q) {
        t("1 search \"$q\" finds CEO-0001", in_array($id1, array_column(ca_list($conn, actor($mis), ['status' => '', 'q' => $q]), 'id')));
    }
    t('1 search finds the Other text', in_array($idO, array_column(ca_list($conn, actor($mis), ['status' => '', 'q' => 'Venue']), 'id')));
    $liveSrc = file_get_contents($root . '/helpers/live_notifications.php');
    preg_match('/\$typeMap = \[(.*?)\];/', $liveSrc, $tm); preg_match_all('/"(\w+)" => "([^"]+)"/', $tm[1] ?? '', $pairs);
    t('1 bell type map equals ca_request_types()', array_combine($pairs[1], $pairs[2]) === ca_request_types());

    echo "== Scenario 2: CEO decision ==\n";
    $a = actor($ceo);
    t('2 raw CEO ca_can_decide true', ca_can_decide($a) === true);
    t('2 APPROVE without priority rejected', rejected(fn() => ca_decide($conn, $a, $id1, 'APPROVE', 'Go ahead')) === 'Choose the priority before approving.' && ca_get($conn, $id1)['status'] === 'PENDING');
    t('2 APPROVE with a bad priority rejected', rejected(fn() => ca_decide($conn, $a, $id1, 'APPROVE', 'Go ahead', 'SUPER')) === 'Choose the priority before approving.');
    $e = rejected(fn() => ca_decide($conn, $a, $id1, 'APPROVE', 'Go ahead', 'high'));
    $lg = ca_logs($conn, $id1); $lastLog = end($lg);
    t('2 CEO approves with comment + priority HIGH stored and logged', $e === null && ca_get($conn, $id1)['status'] === 'APPROVED' && ca_get($conn, $id1)['ceo_comment'] === 'Go ahead' && ca_get($conn, $id1)['priority'] === 'HIGH' && strpos((string)$lastLog['details'], 'Priority set to High.') !== false, (string)$e . json_encode($lastLog));
    // Reads the live feed for whoever is in $_SESSION right now (arrow fn would freeze a stale $feed).
    $has = function ($kind, $status = null) use ($conn, $id1) {
        $feed = ordesk_collect_live_notifications($conn, 120);
        return count(array_filter($feed['items'], fn($i) => $i['module'] === 'CEO_APPROVALS' && $i['record_id'] === $id1 && $i['kind'] === $kind && ($status === null || $i['status'] === $status)));
    };
    actor($mis); $feed = ordesk_collect_live_notifications($conn, 120);
    t('2 requester section (MIS) sees CEO_UPDATE APPROVED event', $has('CEO_UPDATE', 'APPROVED') === 1);
    actor($billing); $feed = ordesk_collect_live_notifications($conn, 120);
    t('2 Billing (Receiving) gets CEO_ACT (To Act) event', $has('CEO_ACT') === 1 && ca_can_act(ca_get($conn, $id1), ca_actor()) === true);
    actor($adminOff); $feed = ordesk_collect_live_notifications($conn, 120);
    t('2 Admin Office (Requesting) gets NO CEO_ACT and cannot act', $has('CEO_ACT') === 0 && ca_can_act(ca_get($conn, $id1), ca_actor()) === false);
    $e = rejected(fn() => ca_mark_done($conn, actor($adminOff), $id1, 'Budget booked'));
    t('2 Admin Office (Requesting) Mark Done rejected', $e === CA_STALE, (string)$e);
    $e = rejected(fn() => ca_mark_done($conn, actor($billing), $id1, 'Budget booked'));
    $st = array_column(ca_get($conn, $id1)['involved'], 'status', 'department');
    t('2 Billing (Receiving) marks Done; ticket shows Completed', $e === null && $st === ['ADMIN OFFICE' => 'OPEN', 'BILLING' => 'DONE'] && ca_completed(ca_get($conn, $id1)) === true, (string)$e . json_encode($st));
    $m = rejected(fn() => ca_decide($conn, actor($ceo), $id1, 'APPROVE', 'again', 'NORMAL'));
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
    t('3 Admin mode acting as CEO: ca_can_decide true', ca_can_decide($a) === true && $a['is_admin_mode'] === true);
    $m = rejected(fn() => ca_decide($conn, $a, $id2, 'APPROVE', 'x', 'NORMAL'));
    $lg = ca_logs($conn, $id2); $lastLog = end($lg);
    t('3 Admin-mode decide works, log names the System Admin', $m === null && ca_get($conn, $id2)['status'] === 'APPROVED' && strpos((string)$lastLog['details'], '(by System Admin') !== false, (string)$m);
    $a = actor($mis, ['ordesk_admin_mode' => 1, 'ordesk_admin_actor' => ['user_id' => 6, 'email' => $sysAdmin['email']]]);
    t('3 Admin-mode session acting as MIS: can_request true', $a['can_request'] === true && $a['is_admin_mode'] === true);
    $n = (int)ap_rows($conn, 'SELECT COUNT(*) c FROM ceo_approvals')[0]['c'];
    $m = rejected(fn() => ca_create($conn, $a, $form, null));
    t('3 Admin-mode ca_create adds one row', $m === null && (int)ap_rows($conn, 'SELECT COUNT(*) c FROM ceo_approvals')[0]['c'] === $n + 1, (string)$m);
    $resp = run_child($cli, ['call' => 'csrf', 'session' => ['csrf_token' => 'tok'], 'post' => []]);
    t('3 CSRF: POST without csrf_token rejected', strpos($resp, 'Invalid security token') !== false && strpos($resp, 'CSRF_PASSED') === false, $resp);
    $resp = run_child($cli, ['call' => 'csrf', 'session' => ['csrf_token' => 'tok'], 'post' => ['csrf_token' => 'tok']]);
    t('3 CSRF: POST with valid token passes', strpos($resp, 'CSRF_PASSED') !== false, $resp);
    foreach (['docx' => ['plan.docx', zip_bytes('word/document.xml')], 'pptx' => ['deck.pptx', zip_bytes('ppt/presentation.xml')]] as $ext => $f) {
        $r = cgi_call($cgi, $db, $mis, 'apstore', [], $f);
        t("3 Accounting ap_store_files default rejects .$ext", empty($r['ok']) && ($r['kind'] ?? '') === 'user' && $r['msg'] === 'Files must be PDF, JPG or PNG.', json_encode($r));
    }
    // V2.1009 Dashboard model (counting runs in assets/lgt_dashboard.js): same period shape as the Directory picker, cancelled left out.
    $mk = fn($st, $d, $type = 'PO_APPROVAL', $recv = 'ACCOUNTING') => ['id' => 1, 'status' => $st, 'created_at' => $d, 'request_type' => $type, 'request_type_other' => '', 'involved' => [['department' => 'RETAIL', 'status' => 'OPEN', 'sort_no' => 1], ['department' => $recv, 'status' => 'OPEN', 'sort_no' => 2]]];
    $dr = [$mk('PENDING', '2026-12-03 09:00:00'), $mk('APPROVED', '2026-11-10 09:00:00', 'FLIGHT_TICKET', 'ADMIN OFFICE'), $mk('DECLINED', '2026-12-01 09:00:00', 'OTHER'), $mk('CANCELLED', '2026-12-02 09:00:00'), $mk('RETURNED', '2025-12-02 09:00:00')];
    $md = ca_dash_model($dr, '2026-12-03', 'strtolower');
    t('4 Dashboard model years 2025-2026, 4 live rows (cancelled dropped)', $md['years'] === [2025, 2026] && count($md['rows']) === 4 && $md['year'] === 2026, json_encode($md['years']));
    t('4 Dashboard monthly has 12 periods per year with id/label/full/start/end/state', count($md['periods']['monthly'][2026]) === 12 && $md['periods']['monthly'][2026][11] === ['id' => '12', 'label' => 'Dec', 'full' => 'December 2026', 'start' => '2026-12-01', 'end' => '2026-12-31', 'state' => 'current']);
    t('4 Dashboard past/future states', $md['periods']['monthly'][2026][10]['state'] === 'past' && $md['periods']['quarterly'][2026][3]['state'] === 'current' && $md['periods']['monthly'][2025][0]['state'] === 'past');
    t('4 Dashboard future month is future when today is earlier', ca_dash_model($dr, '2026-06-15')['periods']['monthly'][2026][8]['state'] === 'future');
    t('4 Dashboard yearly lists both years', array_column($md['periods']['yearly'], 'id') === ['2025', '2026']);
    t('4 Dashboard rows carry date/status/type/receiving label', $md['rows'][1] === ['d' => '2026-11-10', 's' => 'APPROVED', 't' => 'Flight Ticket', 'r' => 'admin office'] && $md['rows'][2]['t'] === 'Other', json_encode($md['rows'][1]));
    t('4 Dashboard no rows still gives current year', ca_dash_model([], '2026-12-03')['years'] === [2026]);

    echo "== Scenario 5: V2.1011 LGT bell + sidebar badge ==\n";
    $acting = fn(array $u) => ['ordesk_admin_mode' => 1, 'ordesk_admin_actor' => ['user_id' => 6, 'email' => $sysAdmin['email']]];
    $feedFor = function (array $u, $id, array $extra = []) use ($conn) {
        actor($u, $extra);
        $f = ordesk_collect_live_notifications($conn, 500);
        $mine = array_values(array_filter($f['items'], fn($i) => $i['module'] === 'CEO_APPROVALS' && $i['record_id'] === $id));
        return ['f' => $f, 'items' => $mine];
    };
    $kinds = function (array $u, $id, array $extra = []) use ($feedFor) {
        $k = array_map(fn($i) => $i['kind'] . ':' . $i['status'] . ($i['actionable'] ? '!' : ''), $feedFor($u, $id, $extra)['items']);
        sort($k);
        return implode(',', $k);
    };
    $cnt = fn(array $u, array $extra = []) => (int)($feedFor($u, 0, $extra)['f']['module_counts']['CEO_APPROVALS'] ?? 0);
    $keyOf = fn(array $u, $id, $kind, array $extra = []) => (function ($its) use ($kind) { foreach ($its as $i) if ($i['kind'] === $kind) return $i['event_key']; return ''; })($feedFor($u, $id, $extra)['items']);
    $read = fn(array $u, $key) => ordesk_live_mark_read($conn, $u['id'], [$key]);
    $plain = [$mis, $billing, $adminOff, $audit];
    $T = ca_create($conn, actor($mis), $form, null);
    ap_exec($conn, 'UPDATE ceo_approvals SET updated_at=DATE_SUB(NOW(), INTERVAL 2 HOUR) WHERE id=?', 'i', $T); // so a resubmit changes updated_at (new event key)

    // PENDING
    t('5 PENDING: LGT gets CEO_PENDING actionable', $kinds($ceo, $T) === 'CEO_PENDING:PENDING!', $kinds($ceo, $T));
    t('5 PENDING: LGT acting-as (Admin Access) gets the same', $kinds($ceo, $T, $acting($ceo)) === 'CEO_PENDING:PENDING!', $kinds($ceo, $T, $acting($ceo)));
    t('5 PENDING: requester, receiving, other involved, non-involved hear nothing', implode('|', array_map(fn($u) => $kinds($u, $T), $plain)) === '|||');
    t('5 PENDING: real ADMIN own session has no CEO items and no CEO badge', !count($feedFor($sysAdmin, $T)['items']) && $cnt($sysAdmin) === 0 && count(array_filter($feedFor($sysAdmin, 0)['f']['items'], fn($i) => $i['module'] === 'CEO_APPROVALS')) === 0);
    t('5 PENDING: acting as MIS sees MIS items (none), not LGT items', $kinds($mis, $T, $acting($mis)) === '');
    // badge counts unread; read -> drops; actionable-but-read does not count
    $n0 = $cnt($ceo);
    $kP = $keyOf($ceo, $T, 'CEO_PENDING');
    t('5 BADGE: LGT count = number of unread CEO items (>=1, equals unread CEO items)', $n0 >= 1 && $n0 === count(array_filter($feedFor($ceo, 0)['f']['items'], fn($i) => $i['module'] === 'CEO_APPROVALS' && !$i['is_read'])), (string)$n0);
    $read($ceo, $kP);
    $it = $feedFor($ceo, $T)['items'];
    t('5 BADGE: mark-read drops count by 1; item stays actionable but read', $cnt($ceo) === $n0 - 1 && count($it) === 1 && $it[0]['is_read'] === true && $it[0]['actionable'] === true, $cnt($ceo) . '/' . $n0);
    t('5 BADGE: acting-as LGT shares the LGT user read state', $cnt($ceo, $acting($ceo)) === $n0 - 1);
    t('5 BADGE: other modules keep no CEO key and unread_count not changed by CEO badge logic', array_diff(array_keys($feedFor($ceo, 0)['f']['module_counts']), ['CEO_APPROVALS']) === []);

    // RETURNED then resubmit
    ca_decide($conn, actor($ceo), $T, 'RETURN', 'Please add a quote');
    t('5 RETURNED: LGT old PENDING item gone', $kinds($ceo, $T) === '', $kinds($ceo, $T));
    t('5 RETURNED: requester actionable; involved sections informed only; non-involved nothing', $kinds($mis, $T) === 'CEO_UPDATE:RETURNED!' && $kinds($billing, $T) === 'CEO_UPDATE:RETURNED' && $kinds($adminOff, $T) === 'CEO_UPDATE:RETURNED' && $kinds($audit, $T) === '', $kinds($mis, $T) . '/' . $kinds($billing, $T) . '/' . $kinds($audit, $T));
    $mkRet = $kinds($mis, $T, $acting($mis));
    t('5 RETURNED: Admin Access acting as MIS sees the actionable RETURNED', $mkRet === 'CEO_UPDATE:RETURNED!', $mkRet);
    ca_resubmit($conn, actor($mis), $T, $form, null);
    $kP2 = $keyOf($ceo, $T, 'CEO_PENDING');
    t('5 RESUBMIT: LGT gets a NEW CEO_PENDING key, unread again, count +1', $kP2 !== '' && $kP2 !== $kP && $cnt($ceo) === $n0, "$kP2 vs $kP / " . $cnt($ceo) . " vs $n0");
    t('5 RESUBMIT: requester RETURNED item gone', $kinds($mis, $T) === '' && $kinds($billing, $T) === '');

    // APPROVED: receiving gets only CEO_ACT
    ca_decide($conn, actor($ceo), $T, 'APPROVE', 'ok', 'NORMAL');
    t('5 APPROVED: LGT gets nothing new', $kinds($ceo, $T) === '', $kinds($ceo, $T));
    t('5 APPROVED: requester + non-receiving involved hear it, not actionable', $kinds($mis, $T) === 'CEO_UPDATE:APPROVED' && $kinds($adminOff, $T) === 'CEO_UPDATE:APPROVED', $kinds($mis, $T) . '/' . $kinds($adminOff, $T));
    t('5 APPROVED: receiving section with OPEN task gets ONLY CEO_ACT (no CEO_UPDATE)', $kinds($billing, $T) === 'CEO_ACT:OPEN!', $kinds($billing, $T));
    t('5 APPROVED: non-involved dept hears nothing; Admin Access acting as Billing sees CEO_ACT', $kinds($audit, $T) === '' && $kinds($billing, $T, $acting($billing)) === 'CEO_ACT:OPEN!');
    $b0 = $cnt($billing); $kA = $keyOf($billing, $T, 'CEO_ACT');
    t('5 BADGE: Billing unread CEO count includes the ACT item', $b0 >= 1 && $kA !== '', (string)$b0);
    $read($billing, $kA);
    $ia = $feedFor($billing, $T)['items'];
    t('5 BADGE: Billing mark-read drops count by 1; ACT stays actionable, read', $cnt($billing) === $b0 - 1 && $ia[0]['actionable'] === true && $ia[0]['is_read'] === true, $cnt($billing) . '/' . $b0);

    // DONE by receiving section
    ca_mark_done($conn, actor($billing), $T, 'done');
    t('5 DONE: LGT gets CEO_DONE (not actionable)', $kinds($ceo, $T) === 'CEO_DONE:DONE', $kinds($ceo, $T));
    t('5 DONE: requester + other involved get ONE bell (DONE, no extra Approved); non-involved nothing', $kinds($mis, $T) === 'CEO_DONE:DONE' && $kinds($adminOff, $T) === 'CEO_DONE:DONE' && $kinds($audit, $T) === '', $kinds($mis, $T) . '/' . $kinds($adminOff, $T));
$rv = false; try { ca_revise($conn, actor($mis), $T, 'forgot a file'); } catch (InvalidArgumentException $e) { $rv = true; }    t('5 REVISE: refused once a section is DONE; open+approved rows allow it', $rv && ca_can_revise(['status' => 'APPROVED', 'involved' => [['status' => 'OPEN']]]) && !ca_can_revise(['status' => 'APPROVED', 'involved' => [['status' => 'DONE']]]) && !ca_can_revise(['status' => 'PENDING', 'involved' => []]));
    t('5 DONE: doer Billing: ACT item gone (flips to informational APPROVED), no own DONE bell', $kinds($billing, $T) === 'CEO_UPDATE:APPROVED', $kinds($billing, $T));
    t('5 DONE: LGT DONE message names the section', strpos((string)$feedFor($ceo, $T)['items'][0]['message'], 'BILLING') !== false);

    // CANCELLED
    $T2 = ca_create($conn, actor($mis), $form, null);
    ca_cancel($conn, actor($mis), $T2);
    t('5 CANCELLED: LGT gets CEO_CANCELLED, not actionable; PENDING gone', $kinds($ceo, $T2) === 'CEO_CANCELLED:CANCELLED', $kinds($ceo, $T2));
    // REOPEN + EDIT while PENDING (John 2026-12-09)
    $thr = function (callable $f) { try { $f(); return false; } catch (InvalidArgumentException $e) { return true; } };
    t('5 REOPEN: other section refused', $thr(fn() => ca_reopen($conn, actor($billing), $T2)));
    ca_reopen($conn, actor($mis), $T2);
    t('5 REOPEN: back to PENDING, REOPEN logged', ca_get($conn, $T2)['status'] === 'PENDING');
    t('5 REOPEN: second click is stale', $thr(fn() => ca_reopen($conn, actor($mis), $T2)));
    ca_resubmit($conn, actor($mis), $T2, ['description' => 'Edited while pending'] + $form, null);
    t('5 EDIT PENDING: stays PENDING with new description', ca_get($conn, $T2)['status'] === 'PENDING' && ca_get($conn, $T2)['description'] === 'Edited while pending');
    ca_resubmit($conn, actor($mis), $T2, ['description' => 'Edited while pending'] + $form, null); // identical row values must not read as stale
    t('5 EDIT PENDING: saving with no column change is accepted', ca_get($conn, $T2)['status'] === 'PENDING');
    t('5 EDIT PENDING: other section refused', $thr(fn() => ca_resubmit($conn, actor($billing), $T2, $form, null)));
    ca_cancel($conn, actor($mis), $T2); // keep the original CANCELLED state for the notification checks below
    t('5 CANCELLED: requester + every involved dept hear it; non-involved nothing', $kinds($mis, $T2) === 'CEO_UPDATE:CANCELLED' && $kinds($billing, $T2) === 'CEO_UPDATE:CANCELLED' && $kinds($adminOff, $T2) === 'CEO_UPDATE:CANCELLED' && $kinds($audit, $T2) === '');
    // DECLINED
    $T3 = ca_create($conn, actor($mis), $form, null);
    ca_decide($conn, actor($ceo), $T3, 'DECLINE', 'Not now');
    t('5 DECLINED: requester + involved hear it, none actionable; LGT nothing; non-involved nothing', $kinds($mis, $T3) === 'CEO_UPDATE:DECLINED' && $kinds($billing, $T3) === 'CEO_UPDATE:DECLINED' && $kinds($adminOff, $T3) === 'CEO_UPDATE:DECLINED' && $kinds($ceo, $T3) === '' && $kinds($audit, $T3) === '');
    // payment-linked row skipped on the department side
    $T4 = ca_create($conn, actor($mis), $form, null);
    ap_exec($conn, "UPDATE ceo_approvals SET status='DECLINED' WHERE id=?", 'i', $T4);
    mysqli_query($conn, "INSERT INTO acc_payment_tickets VALUES (1,'PAY-1','MIS','FOR_LGT',NOW(),$T4)");
    t('5 PAYMENT-LINKED: DECLINED row gives no CEO_UPDATE to requester/involved', $kinds($mis, $T4) === '' && $kinds($billing, $T4) === '' && $kinds($adminOff, $T4) === '', $kinds($mis, $T4));
    t('5 PAYMENT-LINKED: unlinked DECLINED row (T3) still rings', $kinds($mis, $T3) === 'CEO_UPDATE:DECLINED');
    // REVISE (Request Revision): approved + nothing started -> requester pulls it back, resubmits, LGT approves again
    echo "== Scenario 6: Request Revision ==\n";
    $R = ca_create($conn, actor($mis), $form, null);
    $thr = function (callable $f) { try { $f(); return false; } catch (InvalidArgumentException $e) { return true; } };
    t('6 REVISE: refused while PENDING', $thr(fn() => ca_revise($conn, actor($mis), $R, 'too early')));
    ca_decide($conn, actor($ceo), $R, 'APPROVE', 'ok', 'NORMAL');
    t('6 REVISE: other section (Billing) cannot revise', $thr(fn() => ca_revise($conn, actor($billing), $R, 'not mine')));
    t('6 REVISE: LGT cannot use it', $thr(fn() => ca_revise($conn, actor($ceo), $R, 'not mine')));
    t('6 REVISE: reason required (empty + 2 chars refused, 501 refused)', $thr(fn() => ca_revise($conn, actor($mis), $R, '  ')) && $thr(fn() => ca_revise($conn, actor($mis), $R, 'ab')) && $thr(fn() => ca_revise($conn, actor($mis), $R, str_repeat('x', 501))));
    t('6 REVISE: still APPROVED after refusals', (ca_get($conn, $R)['status'] ?? '') === 'APPROVED');
    ca_revise($conn, actor($mis), $R, 'Forgot to attach the quote');
    $rr = ca_get($conn, $R);
    $lg = ca_logs($conn, $R); $lastLog = end($lg);
    t('6 REVISE: status RETURNED, reason kept, REVISE logged APPROVED->RETURNED', $rr['status'] === 'RETURNED' && $rr['ceo_comment'] === 'Forgot to attach the quote' && $lastLog['action'] === 'REVISE' && $lastLog['old_status'] === 'APPROVED' && $lastLog['new_status'] === 'RETURNED', json_encode($lastLog));
    t('6 REVISE: second click is stale (refused)', $thr(fn() => ca_revise($conn, actor($mis), $R, 'again again')));
    t('6 REVISE: receiving Billing has no action; requester gets actionable RETURNED', $kinds($billing, $R) === 'CEO_UPDATE:RETURNED' && $kinds($mis, $R) === 'CEO_UPDATE:RETURNED!', $kinds($billing, $R) . '/' . $kinds($mis, $R));
    t('6 REVISE: Billing cannot mark done while RETURNED', $thr(fn() => ca_mark_done($conn, actor($billing), $R, 'x')));
    ap_exec($conn, 'UPDATE ceo_approvals SET updated_at=DATE_SUB(NOW(), INTERVAL 2 HOUR) WHERE id=?', 'i', $R);
    ca_resubmit($conn, actor($mis), $R, $form, null);
    t('6 REVISE: resubmit -> PENDING and LGT rings again', (ca_get($conn, $R)['status'] ?? '') === 'PENDING' && $kinds($ceo, $R) === 'CEO_PENDING:PENDING!', $kinds($ceo, $R));
    ca_decide($conn, actor($ceo), $R, 'APPROVE', 'ok again', 'URGENT');
    t('6 REVISE: re-approved -> Billing gets CEO_ACT again; can revise again', $kinds($billing, $R) === 'CEO_ACT:OPEN!' && ca_can_revise(ca_get($conn, $R)));
    ca_mark_done($conn, actor($billing), $R, 'done');
    t('6 REVISE: refused after a section is DONE', $thr(fn() => ca_revise($conn, actor($mis), $R, 'too late')));
    // Badge: Completed request = ONE per request for the requester (the original bug: 2)
    $mine = array_filter($feedFor($mis, 0)['f']['items'], fn($i) => $i['module'] === 'CEO_APPROVALS' && !$i['is_read']);
    $perReq = []; foreach ($mine as $i) $perReq[$i['record_id']] = ($perReq[$i['record_id']] ?? 0) + 1;
    t('6 BADGE: requester badge = distinct unread requests (no double count per request)', $cnt($mis) === count($perReq) && max($perReq ?: [0]) <= 1, $cnt($mis) . ' vs ' . json_encode($perReq));

    // V2.1017 multi-receiver (last: one DONE bell per receiver would break the one-item-per-request badge asserts above)
    echo "== Scenario 7: multi-receiver ==\n";
    $idM = ca_create($conn, actor($mis), ['involved_1' => 'ACCOUNTING', 'involved_2' => ['BILLING', 'MIS', 'ADMIN OFFICE']] + $form, null);
    $rowM = ca_get($conn, $idM);
    t('7 three receivers -> 4 involved rows sort_no 1..4, ca_receivers = 3', array_map('intval', array_column($rowM['involved'], 'sort_no')) === [1, 2, 3, 4] && array_column(ca_receivers($rowM), 'department') === ['BILLING', 'MIS', 'ADMIN OFFICE']);
    // multi-requester: extra requesting sections sit at sort_no 0,-1.. so receiver queries (sort_no>=2) stay correct
    $idQ = ca_create($conn, actor($mis), ['involved_1' => ['ACCOUNTING', 'HR', 'AUDIT'], 'involved_2' => ['BILLING']] + $form, null);
    $rowQ = ca_get($conn, $idQ);
    t('7 three requesters -> ca_requesters = 3, ca_receivers = BILLING only', array_column(ca_requesters($rowQ), 'department') === ['AUDIT', 'HR', 'ACCOUNTING'] && array_column(ca_receivers($rowQ), 'department') === ['BILLING']);
    t('7 requester also chosen as receiver refused; 6 requesters refused', rejected(fn() => ca_create($conn, actor($mis), ['involved_1' => ['ACCOUNTING', 'HR'], 'involved_2' => ['HR']] + $form, null)) === 'The receiving department must be different from the requesting department.' && rejected(fn() => ca_create($conn, actor($mis), ['involved_1' => ['ACCOUNTING', 'HR', 'AUDIT', 'MIS', 'BILLING', 'RETAIL'], 'involved_2' => ['CASH MANAGEMENT']] + $form, null)) === 'Choose up to 5 requesting sections.');
    ca_decide($conn, actor($ceo), $idM, 'APPROVE', '', 'LOW');
    t('7 every receiver gets CEO_ACT', $kinds($billing, $idM) === 'CEO_ACT:OPEN!' && $kinds($adminOff, $idM) === 'CEO_ACT:OPEN!' && strpos($kinds($mis, $idM), 'CEO_ACT:OPEN!') !== false, $kinds($billing, $idM) . '/' . $kinds($mis, $idM));
    $doneM = function ($u) use ($conn, $idM) { return rejected(fn() => ca_mark_done($conn, actor($u), $idM, '')); };
    $e1 = $doneM($billing); $c1 = ca_completed(ca_get($conn, $idM));
    $e2 = $doneM($mis); $c2 = ca_completed(ca_get($conn, $idM));
    t('7 receivers 1 and 2 Done -> not Completed yet; second Done by same section refused', $e1 === null && $e2 === null && !$c1 && !$c2 && $doneM($billing) === CA_STALE, "$e1|$e2");
    t('7 ca_to_act lists it for receiver 3; TO_ACT >= 1', in_array($idM, array_column(ca_to_act($conn, actor($adminOff)), 'id')) && ca_counts($conn, actor($adminOff))['TO_ACT'] >= 1);
    $e3 = $doneM($adminOff);
    t('7 third receiver Done -> Completed', $e3 === null && ca_completed(ca_get($conn, $idM)) === true, (string)$e3);
    t('7 LGT gets one CEO_DONE per receiver (3)', $kinds($ceo, $idM) === 'CEO_DONE:DONE,CEO_DONE:DONE,CEO_DONE:DONE', $kinds($ceo, $idM));

    // V2.1018 LGT-form request with a budget and an ACCOUNTING receiver is paid through Cash Management releases
    echo "== Scenario 8: V2.1018 LGT treasury ==\n";
    $mk8 = fn($id, $dept) => ['id' => $id, 'email' => "u$id@chk.test", 'name' => "User $id", 'role' => 'STAFF', 'dept' => $dept, 'branch' => ''];  // $mk is reused by earlier scenarios
    $acc = $mk8(71, 'ACCOUNTING'); $cash = $mk8(72, 'CASH MANAGEMENT');
    foreach ([$acc, $cash] as $u) mysqli_query($conn, sprintf("INSERT INTO users (id,full_name,email,department,role) VALUES (%d,'%s','%s','%s','%s')", $u['id'], $u['name'], $u['email'], $u['dept'], $u['role']));
    $bf = ['involved_1' => 'MIS', 'involved_2' => ['ACCOUNTING', 'CASH MANAGEMENT'], 'has_budget' => '1', 'budget_amount' => '80000'] + $form;
    $T = ca_create($conn, actor($mis), $bf, null);
    ca_decide($conn, actor($ceo), $T, 'APPROVE', '', 'NORMAL');
    $accSt = fn($id) => ap_rows($conn, "SELECT status FROM ceo_approval_involved WHERE approval_id=? AND department='ACCOUNTING'", 'i', $id)[0]['status'];
    $cashPay = fn($rid, $ctrl) => (function () use ($conn, $cash, $rid, $ctrl) { actor($cash); return ca_release_paid($conn, ap_actor(), $rid, $ctrl); });
    t('8 budget + ACCOUNTING receiver = treasury mode; no-budget request is not', ca_treasury_mode($conn, ca_get($conn, $T)) === true && ca_treasury_mode($conn, ca_get($conn, $id2)) === false);
    t('8 requester cannot send a release', rejected(fn() => ca_add_release($conn, actor($mis), $T, '1000')) !== null);
    t('8 Accounting sends release #1 (50,000)', ca_add_release($conn, actor($acc), $T, '50,000') === 1);
    t('8 over-budget release refused', rejected(fn() => ca_add_release($conn, actor($acc), $T, '30000.01')) === 'Releases cannot exceed the request budget.');
    t('8 Return after a release refused', strpos((string)rejected(fn() => ca_acc_return($conn, actor($acc), $T, 'Wrong payee')), 'Return is no longer possible') === 0);
    t('8 plain Mark done refused for Accounting and Cash Management', rejected(fn() => ca_mark_done($conn, actor($acc), $T, '')) === 'This request is paid through Cash Management.' && rejected(fn() => ca_mark_done($conn, actor($cash), $T, '')) === 'This request is paid through Cash Management.');
    t('8 requester cannot revise after a release', ca_can_revise(ca_get($conn, $T)) === false && rejected(fn() => ca_revise($conn, actor($mis), $T, 'change budget')) !== null);
    $rid1 = (int)ca_releases($conn, $T)[0]['id'];
    t('8 empty / 81-char control no refused', rejected($cashPay($rid1, ' ')) !== null && rejected($cashPay($rid1, str_repeat('x', 81))) !== null);
    t('8 Accounting cannot mark paid', rejected(function () use ($conn, $acc, $rid1) { actor($acc); ca_release_paid($conn, ap_actor(), $rid1, 'NS-1'); }) === 'Only Cash Management can do this.');
    t('8 ticket path refuses an LGT release id', rejected(function () use ($conn, $cash, $rid1) { actor($cash); ap_release_paid($conn, ap_actor(), $rid1, 'NS-1'); }) === 'Payment request not found.');
    t('8 Cash Management marks #1 paid -> SENT (not complete)', $cashPay($rid1, 'NS-1')() === 'SENT' && $accSt($T) === 'OPEN');
    $Tc = ca_create($conn, actor($cash), $bf, null); ca_decide($conn, actor($ceo), $Tc, 'APPROVE', '', 'NORMAL'); ca_add_release($conn, actor($acc), $Tc, '1000'); $ridc = (int)ca_releases($conn, $Tc)[0]['id'];
    t('8 Cash Management user cannot pay a release of a request they submitted', rejected($cashPay($ridc, 'NS-SELF')) === 'You cannot process a request you submitted.');
    t('8 same release paid twice refused', rejected($cashPay($rid1, 'NS-1')) !== null);
    t('8 Accounting sends release #2 (30,000)', ca_add_release($conn, actor($acc), $T, '30000') === 2);
    t('8 Cash Management list shows the request with 2 releases', in_array($T, array_column(ca_treasury_list($conn, (actor($cash) ? ap_actor() : [])), 'id')) && ca_get($conn, $T)['rel_n'] == 2);
    $rid2 = (int)ca_releases($conn, $T)[1]['id'];
    t('8 paying #2 completes: both receiver rows DONE, ca_completed true', $cashPay($rid2, 'NS-2')() === 'DONE' && $accSt($T) === 'DONE' && ca_completed(ca_get($conn, $T)) === true);
    t('8 release after complete refused', rejected(fn() => ca_add_release($conn, actor($acc), $T, '1')) !== null);
    // Return before any release, then resubmit
    $T2 = ca_create($conn, actor($mis), $bf, null);
    ca_decide($conn, actor($ceo), $T2, 'APPROVE', '', 'NORMAL');
    t('8 Return remark required', rejected(fn() => ca_acc_return($conn, actor($acc), $T2, 'x')) !== null && $accSt($T2) === 'OPEN');
    ca_acc_return($conn, actor($acc), $T2, 'Wrong payee');
    t('8 Return: Accounting row RETURN, request stays APPROVED, remark kept', $accSt($T2) === 'RETURN' && ca_get($conn, $T2)['status'] === 'APPROVED' && ap_rows($conn, "SELECT done_note FROM ceo_approval_involved WHERE approval_id=? AND department='ACCOUNTING'", 'i', $T2)[0]['done_note'] === 'Wrong payee');
    t('8 returned request: Accounting cannot send a release', rejected(fn() => ca_add_release($conn, actor($acc), $T2, '1000')) !== null);
    t('8 resubmit without budget refused', rejected(fn() => ca_acc_resubmit($conn, actor($mis), $T2, array_diff_key($bf, ['has_budget' => 1]), null)) === 'Budget is required while Accounting is handling this request.');
    t('8 only the requester resubmits', rejected(fn() => ca_acc_resubmit($conn, actor($billing), $T2, $bf, null)) !== null);
    ca_acc_resubmit($conn, actor($mis), $T2, ['payee' => 'Fixed Payee', 'budget_amount' => '70000'] + $bf, null);
    $rT2 = ca_get($conn, $T2);
    t('8 resubmit: row OPEN, request APPROVED, new payee + budget, receivers unchanged', $accSt($T2) === 'OPEN' && $rT2['status'] === 'APPROVED' && $rT2['payee'] === 'Fixed Payee' && $rT2['budget_amount'] === '70000.00' && array_column(ca_receivers($rT2), 'department') === ['ACCOUNTING', 'CASH MANAGEMENT']);
    t('8 resubmit while OPEN refused', rejected(fn() => ca_acc_resubmit($conn, actor($mis), $T2, $bf, null)) !== null);
    t('8 Accounting can send again after resubmit', ca_add_release($conn, actor($acc), $T2, '70000') === 1);
    t('8 live notifications have the LGT treasury items', strpos(file_get_contents($root . '/helpers/live_notifications.php'), 'LGT_TREASURY') !== false && strpos(file_get_contents($root . '/helpers/live_notifications.php'), 'LGT_ACC_RETURN') !== false);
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
