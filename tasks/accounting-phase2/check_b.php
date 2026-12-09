<?php
/* V2.954 supplier notice + BIR 2307 check (B6). CLI only. Fixture DB ordesk_chk_accb_<random> is created and dropped here;
   the real DB is never opened. Mail goes to $GLOBALS['ordesk_mail_double']; no SMTP. Uploads run through php-cgi
   (is_uploaded_file) exactly like tasks/accounting-payment-tickets/check.php. */

$root = dirname(__DIR__, 2);
$H = getenv('ORDESK_DB_HOST') ?: 'localhost';
$U = getenv('ORDESK_DB_USER') ?: 'root';
$P = getenv('ORDESK_DB_PASS') ?: '';
$PORT = (int)(getenv('ORDESK_DB_PORT') ?: 3306);

/* ---------- worker mode (php-cgi child for multipart uploads) ---------- */
if (getenv('CHK_JOB') !== false) {
    $job = json_decode(getenv('CHK_JOB'), true);
    $_SESSION = $job['session'];
    $conn = mysqli_connect($H, $U, $P, $job['db'], $PORT);
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/accounting_payments.php';
    if (!function_exists('ordesk_env')) { function ordesk_env($k, $d = '') { $v = getenv($k); return ($v === false || $v === '') ? $d : $v; } } // bootstrap.php is not loaded by the harness
    $a = ap_actor();
    try {
        if ($job['call'] === 'create') $out = ['ok' => true, 'id' => ap_create($conn, $a, $_POST, $_FILES['files'] ?? null)];
        else { // the child has its own mail double; its recorded calls come back in the reply
            $wc = [];
            $GLOBALS['ordesk_mail_double'] = function ($to, $subject, $body, $files) use (&$wc) { $wc[] = compact('to', 'files'); };
            $out = ['ok' => true, 'res' => ap_add_2307($conn, $a, (int)$job['id'], $_FILES['files'] ?? null), 'calls' => $wc];
        }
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
function rejected(callable $fn) {
    try { $fn(); return null; }
    catch (InvalidArgumentException $e) { return $e->getMessage(); }
    catch (Throwable $e) { return 'OTHER:' . get_class($e) . ':' . $e->getMessage(); }
}
function actor(array $u) {
    $_SESSION = ['user_id' => $u['id'], 'email' => $u['email'], 'full_name' => $u['name'], 'role' => $u['role'], 'department' => $u['dept'], 'branch' => $u['branch'] ?? ''];
    unset($GLOBALS['ordesk_module_access_cache']);
    return ap_actor();
}
function cgi_call($cgi, $db, array $user, $call, array $fields, array $files, $id = 0) {
    $b = 'chk' . bin2hex(random_bytes(8)); $body = '';
    foreach ($fields as $k => $v) $body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
    foreach ($files as [$n, $c]) $body .= "--$b\r\nContent-Disposition: form-data; name=\"files[]\"; filename=\"$n\"\r\nContent-Type: application/octet-stream\r\n\r\n$c\r\n";
    $body .= "--$b--\r\n";
    $job = ['call' => $call, 'db' => $db, 'id' => $id, 'session' => ['user_id' => $user['id'], 'email' => $user['email'], 'full_name' => $user['name'], 'role' => $user['role'], 'department' => $user['dept'], 'branch' => $user['branch'] ?? '']];
    $env = array_merge(getenv(), ['CHK_JOB' => json_encode($job), 'REDIRECT_STATUS' => '1', 'SCRIPT_FILENAME' => __FILE__, 'REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => "multipart/form-data; boundary=$b", 'CONTENT_LENGTH' => (string)strlen($body)]);
    $p = proc_open([$cgi, '-q', __FILE__], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($p)) return ['ok' => false, 'kind' => 'noproc', 'msg' => ''];
    fwrite($pipes[0], $body); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    proc_close($p);
    return preg_match('/@@(.*)@@/s', $out, $m) ? json_decode($m[1], true) : ['ok' => false, 'kind' => 'noreply', 'msg' => substr($out, 0, 300)];
}

$PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
$PDF2307 = "%PDF-1.4\n1 0 obj<<>>endobj\n% 2307\ntrailer<<>>\n%%EOF\n";

$db = 'ordesk_chk_accb_' . bin2hex(random_bytes(4));
$admin = mysqli_connect($H, $U, $P, '', $PORT);
if (!$admin) exit("FAIL  cannot connect to MySQL\n");
$conn = null; $created = false; $mkdirs = [];
$year = date('Y'); $month = date('m');
foreach (["private_storage/accounting_payments", "private_storage/accounting_payments/$year", "private_storage/accounting_payments/$year/$month"] as $d) if (!is_dir("$root/$d")) $mkdirs[] = "$root/$d";
$mkdirs = array_reverse($mkdirs);
$mailEnvBefore = getenv('ORDESK_ACC_MAIL_ENABLED'); $stockEnvBefore = getenv('ORDESK_STOCK_MAIL_ENABLED');

try {
    mysqli_query($admin, "CREATE DATABASE `$db` CHARACTER SET utf8mb4");
    $created = true;
    $conn = mysqli_connect($H, $U, $P, $db, $PORT);
    foreach (['V2_949_accounting_payment_tickets.sql', 'V2_954_accounting_supplier_notice.sql', 'V2_1017_lgt_treasury.sql'] as $mig) {
        mysqli_multi_query($conn, file_get_contents($root . '/migrations/' . $mig));
        try { while (mysqli_more_results($conn) && mysqli_next_result($conn)) { } }
        catch (mysqli_sql_exception $e) { if (strpos($mig, 'V2_1017') === false) throw $e; } // V2_1017 ALTERs ceo_approvals, absent in this fixture; its CREATE TABLE runs first
    }
    mysqli_query($conn, "CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE')");
    $mk = function ($id, $role, $dept) { return ['id' => $id, 'email' => "u$id@chk.test", 'name' => "User $id", 'role' => $role, 'dept' => $dept, 'branch' => '']; };
    $sc = $mk(1, 'STOCK_CONTROL', 'STOCK MANAGEMENT'); $accStaff = $mk(2, 'STAFF', 'ACCOUNTING'); $accMgr = $mk(3, 'MANAGER', 'ACCOUNTING'); $cash = $mk(4, 'STAFF', 'CASH MANAGEMENT');
    foreach ([$sc, $accStaff, $accMgr] as $u) {
        mysqli_query($conn, sprintf("INSERT INTO users (id,full_name,email,department,role) VALUES (%d,'%s','%s','%s','%s')", $u['id'], $u['name'], $u['email'], $u['dept'], $u['role']));
    }
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/accounting_payments.php';
    if (!function_exists('ordesk_env')) { function ordesk_env($k, $d = '') { $v = getenv($k); return ($v === false || $v === '') ? $d : $v; } }
    require_once $root . '/helpers/stock_request_mail.php';
    $GLOBALS['conn'] = $conn;
    $cgi = 'C:\xampp\php\php-cgi.exe';
    if (!is_file($cgi)) { t('php-cgi available for multipart uploads', false, $cgi); throw new RuntimeException('no php-cgi'); }
    t('V2.954 migration applied (ap_notice_ready)', ap_notice_ready($conn) === true);

    putenv('ORDESK_ACC_MAIL_ENABLED=1');
    $calls = [];
    $GLOBALS['ordesk_mail_double'] = function ($to, $subject, $body, $files) use (&$calls) { $calls[] = compact('to', 'subject', 'body', 'files'); };
    $base = ['payee' => 'Acme Supplies', 'amount' => '12,500', 'purpose' => 'Display cases', 'due_date' => '', 'cost_ref' => '', 'doc_type' => 'INVOICE'];
    /* new ticket through the real create path, then SUBMITTED -> PAID by two different Accounting users (own-ticket rule) */
    $paid = function (array $fields) use ($cgi, $db, $conn, $sc, $accStaff, $accMgr, $cash, $PDF) {
        $r = cgi_call($cgi, $db, $sc, 'create', $fields, [['invoice.pdf', $PDF]]);
        $id = (int)($r['id'] ?? 0);
        if ($id < 1) throw new RuntimeException('create failed: ' . json_encode($r));
        ap_transition($conn, actor($accStaff), $id, 'START_REVIEW');
        ap_transition($conn, actor($accMgr), $id, 'APPROVE');
        ap_add_release($conn, actor($accStaff), $id, 12500);
        $rid = (int)ap_rows($conn, 'SELECT id FROM acc_payment_releases WHERE ticket_id=?', 'i', $id)[0]['id'];
        ap_release_paid($conn, actor($cash), $rid, 'NS-1');
        mysqli_query($conn, "UPDATE acc_payment_tickets SET disbursement_ref='DV-77' WHERE id=$id");
        return $id;
    };
    $notices = fn($id) => ap_rows($conn, 'SELECT status FROM acc_supplier_notices WHERE ticket_id=? ORDER BY id', 'i', $id);

    echo "== B6-1: PAID + email + 2307 -> one SENT, only the 2307 attached ==\n";
    $id1 = $paid($base + ['supplier_email' => 'supplier@chk.test', 'needs_2307' => '1']);
    $a = actor($accStaff);
    t('1 PAID, no 2307 yet -> HELD, nothing mailed', ap_send_notice($conn, $a, $id1) === 'HELD' && !$calls);
    $r = cgi_call($cgi, $db, $accStaff, 'add2307', [], [['bir2307.pdf', $PDF2307]], $id1);
    t('1 staff attaches 2307 -> held notice sent now', !empty($r['ok']) && ($r['res'] ?? '') === 'SENT', json_encode($r));
    $sent = array_filter($notices($id1), fn($n) => $n['status'] === 'SENT');
    $f2307 = ap_rows($conn, "SELECT stored_path, original_name FROM acc_payment_ticket_files WHERE ticket_id=? AND doc_type='BIR_2307'", 'i', $id1);
    $wc = $r['calls'] ?? [];
    t('1 exactly 1 SENT row, 1 mail to supplier', count($sent) === 1 && count($wc) === 1 && ($wc[0]['to'] ?? '') === 'supplier@chk.test', json_encode($wc));
    t('1 attachments === [the 2307 file] only (invoice not attached)', count($f2307) === 1 && count($wc[0]['files'] ?? []) === 1
        && realpath($wc[0]['files'][0][0]) === realpath("$root/" . $f2307[0]['stored_path']) && $wc[0]['files'][0][1] === 'bir2307.pdf', json_encode($wc[0]['files'] ?? null));
    t('1 ap_notice_status starts with Sent', strpos(ap_notice_status($conn, $id1), 'Sent ') === 0, ap_notice_status($conn, $id1));

    echo "== B6-2: no email / invalid email ==\n";
    $n0 = count($calls);
    $id2 = $paid($base);
    t('2 no email -> PAID, send_notice NONE, 0 notice rows, no mail', ap_get($conn, $id2)['status'] === 'PAID' && ap_send_notice($conn, actor($accStaff), $id2) === 'NONE' && count($notices($id2)) === 0 && count($calls) === $n0);
    t('2 status text "Not sent (no email)"', ap_notice_status($conn, $id2) === 'Not sent (no email)', ap_notice_status($conn, $id2));
    $m = rejected(fn() => ap_clean_input($base + ['supplier_email' => 'not-an-email']));
    t('2 invalid email === Enter a valid supplier email.', $m === 'Enter a valid supplier email.', (string)$m);

    echo "== B6-3: mail failure never rolls back PAID ==\n";
    $GLOBALS['ordesk_mail_double'] = function () { throw new RuntimeException('smtp down'); };
    $id3 = $paid($base + ['supplier_email' => 'supplier@chk.test']);
    $a = actor($accStaff);
    $res = ap_send_notice($conn, $a, $id3);
    t('3 double throws -> FAILED, ticket still PAID, 1 FAILED row', $res === 'FAILED' && ap_get($conn, $id3)['status'] === 'PAID' && array_column($notices($id3), 'status') === ['FAILED'], $res);
    $m = rejected(fn() => ap_resend_notice($conn, $a, $id3));
    t('3 immediate resend === Please wait 10 minutes before resending.', $m === 'Please wait 10 minutes before resending.', (string)$m);
    t('3 failed notice shown as Failed', strpos(ap_notice_status($conn, $id3), 'Failed ') === 0, ap_notice_status($conn, $id3));

    echo "== Stock mail flag (shared sender regression) ==\n";
    putenv('ORDESK_STOCK_MAIL_ENABLED=0');
    $before = count($calls); $hit = false;
    $GLOBALS['ordesk_mail_double'] = function () use (&$hit) { $hit = true; };
    t('stockreq_notify_manager_email === false with ORDESK_STOCK_MAIL_ENABLED=0, nothing sent', stockreq_notify_manager_email($conn, 1, 'PENDING_MANAGER_APPROVAL') === false && !$hit && count($calls) === $before);
} catch (Throwable $e) {
    t('check script ran without exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    unset($GLOBALS['ordesk_mail_double']);
    putenv($mailEnvBefore === false ? 'ORDESK_ACC_MAIL_ENABLED' : "ORDESK_ACC_MAIL_ENABLED=$mailEnvBefore");
    putenv($stockEnvBefore === false ? 'ORDESK_STOCK_MAIL_ENABLED' : "ORDESK_STOCK_MAIL_ENABLED=$stockEnvBefore");
    if ($conn) {
        $res = @mysqli_query($conn, 'SELECT stored_path FROM acc_payment_ticket_files');
        while ($res && ($row = mysqli_fetch_row($res))) @unlink($root . '/' . $row[0]);
    }
    foreach ($mkdirs as $d) @rmdir($d);
    if ($created) mysqli_query($admin, "DROP DATABASE `$db`");
    $left = mysqli_query($admin, "SHOW DATABASES LIKE '$db'");
    echo ($left && mysqli_num_rows($left) === 0 ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n");
}
echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
