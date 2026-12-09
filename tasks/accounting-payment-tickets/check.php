<?php
/* V2.949 Accounting payment tickets check. CLI only. Fixture DB ordesk_chk_acc_<random> is created and dropped here;
   the real DB is never opened. Upload-based calls (create/resubmit) run through php-cgi because is_uploaded_file()
   and move_uploaded_file() only accept files PHP itself received in a multipart request. */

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
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/accounting_payments.php';
    $a = ap_actor();
    try {
        if ($job['call'] === 'create') $out = ['ok' => true, 'id' => ap_create($conn, $a, $_POST, $_FILES['files'] ?? null)];
        else { ap_resubmit($conn, $a, (int)$job['id'], $_POST, $_FILES['files'] ?? null); $out = ['ok' => true]; }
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
/** Returns the user-safe message when the call throws InvalidArgumentException, else null (or 'OTHER:...' for other errors). */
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
function run_child($exe, array $job, $body = null, $ctype = '') {
    $env = array_merge(getenv(), ['CHK_JOB' => json_encode($job), 'REDIRECT_STATUS' => '1', 'SCRIPT_FILENAME' => __FILE__]);
    $args = [$exe, '-q'];
    if ($body !== null) $env += ['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => $ctype, 'CONTENT_LENGTH' => (string)strlen($body)];
    if (basename($exe) === 'php.exe' || basename($exe) === 'php') $args = [$exe, __FILE__];
    else $args[] = __FILE__;
    $p = proc_open($args, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($p)) return '';
    fwrite($pipes[0], (string)$body); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    proc_close($p);
    return $out;
}
/** Create/resubmit through php-cgi with a real multipart upload. $files = [[name, content], ...]. */
function cgi_call($cgi, $db, array $user, $call, array $fields, array $files, $id = 0) {
    $b = 'chk' . bin2hex(random_bytes(8)); $body = '';
    foreach ($fields as $k => $v) $body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
    foreach ($files as [$n, $c]) $body .= "--$b\r\nContent-Disposition: form-data; name=\"files[]\"; filename=\"$n\"\r\nContent-Type: application/octet-stream\r\n\r\n$c\r\n";
    $body .= "--$b--\r\n";
    $out = run_child($cgi, ['call' => $call, 'db' => $db, 'id' => $id, 'session' => ['user_id' => $user['id'], 'email' => $user['email'], 'full_name' => $user['name'], 'role' => $user['role'], 'department' => $user['dept'], 'branch' => $user['branch'] ?? '']], $body, "multipart/form-data; boundary=$b");
    return preg_match('/@@(.*)@@/s', $out, $m) ? json_decode($m[1], true) : ['ok' => false, 'kind' => 'noreply', 'msg' => substr($out, 0, 300)];
}

$PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
$PNG = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

$db = 'ordesk_chk_acc_' . bin2hex(random_bytes(4));
$admin = mysqli_connect($H, $U, $P, '', $PORT);
if (!$admin) exit("FAIL  cannot connect to MySQL\n");
$conn = null; $created = false; $mkdirs = [];
$year = date('Y'); $month = date('m');
foreach (["private_storage/accounting_payments", "private_storage/accounting_payments/$year", "private_storage/accounting_payments/$year/$month"] as $d) if (!is_dir("$root/$d")) $mkdirs[] = "$root/$d";
$mkdirs = array_reverse($mkdirs);

try {
    mysqli_query($admin, "CREATE DATABASE `$db` CHARACTER SET utf8mb4");
    $created = true;
    $conn = mysqli_connect($H, $U, $P, $db, $PORT);
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_949_accounting_payment_tickets.sql'));
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    // V2.1017: only its first statement (CREATE TABLE acc_payment_releases); the ceo_approvals ALTER needs a table this fixture does not have
    mysqli_query($conn, explode(';', file_get_contents($root . '/migrations/V2_1017_lgt_treasury.sql'))[0]);
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_1018_lgt_direct_treasury.sql')); // V2.1018: ceo_approval_id + nullable ticket_id (no FK, so no ceo_approvals needed)
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    mysqli_query($conn, "CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE')");
    $mk = function ($id, $role, $dept, $branch = '') { return ['id' => $id, 'email' => "u$id@chk.test", 'name' => "User $id", 'role' => $role, 'dept' => $dept, 'branch' => $branch]; };
    $sc = $mk(1, 'STOCK_CONTROL', 'STOCK MANAGEMENT'); $accStaff = $mk(2, 'STAFF', 'ACCOUNTING'); $accMgr = $mk(3, 'MANAGER', 'ACCOUNTING');
    $adminOff = $mk(4, 'STAFF', 'ADMIN OFFICE'); $viewer = $mk(5, 'STOCK_CONTROL_VIEWER', 'STOCK MANAGEMENT'); $retail = $mk(6, 'RETAIL', '', 'TESTBR');
    $ceo = $mk(7, 'CEO', ''); $sysAdmin = $mk(8, 'ADMIN', 'MIS'); $cash = $mk(9, 'STAFF', 'CASH MANAGEMENT');
    foreach ([$sc, $accStaff, $accMgr, $adminOff, $viewer, $retail, $ceo, $sysAdmin, $cash] as $u) {
        mysqli_query($conn, sprintf("INSERT INTO users (id,full_name,email,department,role) VALUES (%d,'%s','%s','%s','%s')", $u['id'], $u['name'], $u['email'], $u['dept'], $u['role']));
    }
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/security.php';
    require_once $root . '/helpers/accounting_payments.php';
    require_once $root . '/helpers/live_notifications.php';
    $GLOBALS['conn'] = $conn; // ordesk_access_db() and notifications read the global: fixture only.
    $cgi = 'C:\xampp\php\php-cgi.exe';
    $cli = PHP_BINARY;
    if (!is_file($cgi)) { t('php-cgi available for multipart uploads', false, $cgi); throw new RuntimeException('no php-cgi'); }
    $form = ['payee' => 'Acme Supplies', 'amount' => '12,500', 'purpose' => 'Display cases', 'due_date' => '', 'cost_ref' => 'CC-100', 'doc_type' => 'INVOICE'];

    echo "== Scenario 1: happy path ==\n";
    $r = cgi_call($cgi, $db, $sc, 'create', $form, [['invoice.pdf', $PDF]]);
    t('1 STOCK_CONTROL creates request with invoice.pdf', !empty($r['ok']), json_encode($r));
    $id1 = (int)($r['id'] ?? 0);
    $tk = ap_get($conn, $id1);
    t('1 ticket_no ACC-' . $year . '-0001 status SUBMITTED amount 12500.00 PHP', $tk && $tk['ticket_no'] === "ACC-$year-0001" && $tk['status'] === 'SUBMITTED' && $tk['amount'] === '12500.00' && $tk['currency'] === 'PHP', json_encode($tk));
    t('1 one INVOICE file stored under private_storage/accounting_payments', count($f = ap_files($conn, $id1)) === 1 && $f[0]['doc_type'] === 'INVOICE' && strpos($f[0]['stored_path'], 'private_storage/accounting_payments/') === 0 && is_file("$root/" . $f[0]['stored_path']));
    $a = actor($accStaff);
    $feed = ordesk_collect_live_notifications($conn, 120);
    $ev = array_filter($feed['items'], fn($i) => $i['module'] === 'ACCOUNTING' && $i['record_id'] === $id1 && $i['kind'] === 'ACC_REVIEW');
    t('1 Accounting staff gets ACC_REVIEW notification event for new ticket', count($ev) === 1, 'items=' . count($feed['items']));
    t('1 acc staff assigns self', rejected(fn() => ap_assign($conn, $a, $id1, $a['user_id'])) === null);
    t('1 acc staff START_REVIEW -> IN_REVIEW', ($e = rejected(function() use (&$s, $conn, $a, $id1) { $s = ap_transition($conn, $a, $id1, 'START_REVIEW'); }) ) === null && $s === 'IN_REVIEW', (string)$e);
    $a = actor($accMgr);
    $feed = ordesk_collect_live_notifications($conn, 120);
    t('1 Accounting manager gets ACC_APPROVE event', count(array_filter($feed['items'], fn($i) => $i['module'] === 'ACCOUNTING' && $i['record_id'] === $id1 && $i['kind'] === 'ACC_APPROVE')) === 1);
    t('1 acc MANAGER approves -> APPROVED', ($e = rejected(function() use (&$s, $conn, $a, $id1) { $s = ap_transition($conn, $a, $id1, 'APPROVE'); }) ) === null && $s === 'APPROVED', (string)$e);
    // V2.1017: Accounting sends releases (max 5, total <= amount) -> Cash Management pays each with a NetSuite control no. -> last one completes
    t('1 fixture has acc_payment_releases (ap_releases_ready)', ap_releases_ready($conn));
    t('1 MARK_PAID removed (Unknown action)', ($m = rejected(fn() => ap_transition($conn, actor($accStaff), $id1, 'MARK_PAID'))) === 'Unknown action.', (string)$m);
    t('1 Cash Management cannot add a release', ($m = rejected(fn() => ap_add_release($conn, actor($cash), $id1, '100'))) === 'Only Accounting can do this.', (string)$m);
    t('1 release over the request amount rejected', ($m = rejected(fn() => ap_add_release($conn, actor($accStaff), $id1, '12500.01'))) === 'Releases cannot exceed the request amount.', (string)$m);
    t('1 zero release rejected', ($m = rejected(fn() => ap_add_release($conn, actor($accStaff), $id1, '0'))) === 'Enter an amount greater than 0 (up to 2 decimals).', (string)$m);
    t('1 Cash Management cannot view the APPROVED ticket yet', ap_can_view(ap_get($conn, $id1), actor($cash)) === false);
    t('1 release #1 7,500 sent -> FOR_TREASURY', ($m = rejected(fn() => ap_add_release($conn, actor($accStaff), $id1, '7,500'))) === null && ap_get($conn, $id1)['status'] === 'FOR_TREASURY', (string)$m);
    t('1 release #2 5,000 sent (sum = 12,500)', ($m = rejected(fn() => ap_add_release($conn, actor($accStaff), $id1, '5000'))) === null, (string)$m);
    t('1 one more centavo over the total rejected', rejected(fn() => ap_add_release($conn, actor($accStaff), $id1, '0.01')) === 'Releases cannot exceed the request amount.');
    $rel = ap_releases($conn, $id1);
    t('1 two SENT releases #1/#2 with amounts 7500.00/5000.00', array_column($rel, 'release_no') == [1, 2] && array_column($rel, 'amount') === ['7500.00', '5000.00'] && array_column($rel, 'status') === ['SENT', 'SENT'], json_encode($rel));
    $feed = (actor($cash) ? ordesk_collect_live_notifications($conn, 120) : []);
    t('1 Cash Management gets 2 ACC_TREASURY bells, can view FOR_TREASURY ticket, sees it in ap_treasury_list', count(array_filter($feed['items'], fn($i) => $i['record_id'] === $id1 && $i['kind'] === 'ACC_TREASURY')) === 2 && ap_can_view(ap_get($conn, $id1), actor($cash)) && in_array($id1, array_map('intval', array_column(ap_treasury_list($conn, actor($cash)), 'id')), true));
    t('1 Accounting cannot mark a release paid', ($m = rejected(fn() => ap_release_paid($conn, actor($accStaff), $rel[0]['id'], 'NS-1'))) === 'Only Cash Management can do this.', (string)$m);
    t('1 release paid without NetSuite control no. rejected', ($m = rejected(fn() => ap_release_paid($conn, actor($cash), $rel[0]['id'], '  '))) === 'Enter the NetSuite control number (max 80 characters).', (string)$m);
    t('1 release #1 paid -> ticket stays FOR_TREASURY', ($e = rejected(function() use (&$s, $conn, $cash, $rel) { $s = ap_release_paid($conn, actor($cash), $rel[0]['id'], 'NS-1000'); })) === null && $s === 'FOR_TREASURY', (string)$e);
    t('1 same release paid twice rejected', ($m = rejected(fn() => ap_release_paid($conn, actor($cash), $rel[0]['id'], 'NS-X'))) === 'This request was changed by someone else. Reload and try again.', (string)$m);
    t('1 last release paid -> PAID (auto-Complete)', ($e = rejected(function() use (&$s, $conn, $cash, $rel) { $s = ap_release_paid($conn, actor($cash), $rel[1]['id'], 'NS-1001'); })) === null && $s === 'PAID', (string)$e);
    // V2.1018: an LGT release (ticket_id NULL) never enters ticket paths
    t('1 V2.1018 guard ap_releases_ca_ready true', ap_releases_ca_ready($conn) === true);
    mysqli_query($conn, "INSERT INTO acc_payment_releases (ticket_id,ceo_approval_id,release_no,amount,status,sent_by,sent_at) VALUES (NULL,999,1,'500.00','SENT',2,NOW())");
    $lgtRid = (int)mysqli_insert_id($conn);
    t('1 ap_release_paid on an LGT release id rejected, release stays SENT', ($m = rejected(fn() => ap_release_paid($conn, actor($cash), $lgtRid, 'NS-L'))) === 'Payment request not found.' && ap_rows($conn, 'SELECT status FROM acc_payment_releases WHERE id=?', 'i', $lgtRid)[0]['status'] === 'SENT', (string)$m);
    t('1 ticket releases/sums ignore LGT rows; Cash Management ticket list unchanged', count(ap_releases($conn, $id1)) === 2 && array_sum(array_map(fn($t) => count($t['releases']), ap_treasury_list($conn, actor($cash)))) === 2);
    $feed = (actor($accStaff) ? ordesk_collect_live_notifications($conn, 120) : []);
    t('1 Accounting hears 2 ACC_RELEASE_PAID + 1 ACC_COMPLETE', count(array_filter($feed['items'], fn($i) => $i['record_id'] === $id1 && $i['kind'] === 'ACC_RELEASE_PAID')) === 2 && count(array_filter($feed['items'], fn($i) => $i['record_id'] === $id1 && $i['kind'] === 'ACC_COMPLETE')) === 1);
    $logs = array_column(ap_logs($conn, $id1), 'action');
    t('1 log rows CREATE,ASSIGN,START_REVIEW,APPROVE,SEND_TREASURY,ADD_RELEASE,RELEASE_PAID,RELEASE_PAID,COMPLETE', $logs === ['CREATE', 'ASSIGN', 'START_REVIEW', 'APPROVE', 'SEND_TREASURY', 'ADD_RELEASE', 'RELEASE_PAID', 'RELEASE_PAID', 'COMPLETE'], implode(',', $logs));
    t('1 paid release rows carry control no. + paid date; statuses label Complete / For Cash Management', array_column(ap_releases($conn, $id1), 'release_ref') === ['NS-1000', 'NS-1001'] && ap_releases($conn, $id1)[1]['released_at'] === date('Y-m-d') && ap_statuses()['PAID'] === 'Complete' && ap_statuses()['FOR_TREASURY'] === 'For Cash Management');
    $i6 = mysqli_query($conn, "INSERT INTO acc_payment_tickets (ticket_no,status,payee,amount,purpose,department,created_by,created_by_email,requested_by_name) VALUES ('ACC-T-6','APPROVED','Acme','100.00','p','STOCK MANAGEMENT',1,'u1@chk.test','User 1')") ? (int)mysqli_insert_id($conn) : 0;
    for ($k = 0; $k < 5; $k++) ap_add_release($conn, actor($accStaff), $i6, '10');
    t('1 6th release rejected', ($m = rejected(fn() => ap_add_release($conn, actor($accStaff), $i6, '10'))) === 'A request can have at most 5 releases.' && count(ap_releases($conn, $i6)) === 5, (string)$m);
    t('1 Cash Management cannot pay a release on a ticket it created', ($m = rejected(function () use ($conn, $cash, $i6) { ap_exec($conn, 'UPDATE acc_payment_tickets SET created_by=? WHERE id=?', 'ii', $cash['id'], $i6); ap_release_paid($conn, actor($cash), ap_releases($conn, $i6)[0]['id'], 'NS-6'); })) === 'You cannot process a request you submitted.', (string)$m);
    $a = actor($sc);
    $tk = ap_get($conn, $id1);
    t('1 requester sees PAID with netsuite_ref', ap_can_view($tk, $a) && $tk['status'] === 'PAID' && $tk['netsuite_ref'] === 'NS-1001');
    $feed = ordesk_collect_live_notifications($conn, 120);
    t('1 requester dept gets ACC_UPDATE (PAID) event', count(array_filter($feed['items'], fn($i) => $i['module'] === 'ACCOUNTING' && $i['record_id'] === $id1 && $i['kind'] === 'ACC_UPDATE' && $i['status'] === 'PAID')) === 1);
    t('1 closed ticket cannot be assigned again', ($m = rejected(fn() => ap_assign($conn, actor($accStaff), $id1, 3))) === 'This request is closed and can no longer be changed.', (string)$m);

    echo "== Scenario 2: return loop ==\n";
    $r = cgi_call($cgi, $db, $sc, 'create', $form, [['invoice.pdf', $PDF]]);
    $id2 = (int)($r['id'] ?? 0);
    t('2 second request created as ACC-' . $year . '-0002', ($tk = ap_get($conn, $id2)) && $tk['ticket_no'] === "ACC-$year-0002", json_encode($r));
    $a = actor($accStaff);
    t('2 RETURN without remark rejected', ($m = rejected(fn() => ap_transition($conn, $a, $id2, 'RETURN', ''))) === 'Add a remark explaining what needs to be corrected.', (string)$m);
    t('2 ticket still SUBMITTED after rejected return', ap_get($conn, $id2)['status'] === 'SUBMITTED');
    t('2 RETURN "Missing quotation" -> RETURNED', ($e = rejected(function() use (&$s, $conn, $a, $id2) { $s = ap_transition($conn, $a, $id2, 'RETURN', 'Missing quotation'); }) ) === null && $s === 'RETURNED', (string)$e);
    t('2 last_remarks stored', ap_get($conn, $id2)['last_remarks'] === 'Missing quotation');
    $rv = cgi_call($cgi, $db, $sc, 'resubmit', $form, [['quote.png', $PNG]], $id2);
    t('2 requester resubmits with 2nd file', !empty($rv['ok']), json_encode($rv));
    t('2 status SUBMITTED, 2 files kept', ap_get($conn, $id2)['status'] === 'SUBMITTED' && count(ap_files($conn, $id2)) === 2);
    $la = array_column(ap_logs($conn, $id2), 'action');
    t('2 logs include RETURN and RESUBMIT', in_array('RETURN', $la, true) && in_array('RESUBMIT', $la, true), implode(',', $la));
    $stale = ap_exec($conn, "UPDATE acc_payment_tickets SET status='IN_REVIEW' WHERE id=? AND status=?", 'is', $id2, 'RETURNED');
    t('2 stale guarded update (wrong from-status) changes 0 rows', $stale === 0, (string)$stale);
    t('2 resubmit of a non-RETURNED ticket rejected', ($m = rejected(fn() => ap_resubmit($conn, actor($sc), $id2, $form, null))) === 'Only returned requests can be resubmitted.', (string)$m);

    echo "== Scenario 3: security ==\n";
    $tk2 = ap_get($conn, $id2);
    t('3 other-dept (ADMIN OFFICE) ap_can_view is false', ap_can_view($tk2, actor($adminOff)) === false);
    t('3 other-dept actor cannot transition (not found)', ($m = rejected(fn() => ap_transition($conn, actor($adminOff), $id2, 'CANCEL'))) === 'Payment request not found.', (string)$m);
    t('3 same-dept requester can view', ap_can_view($tk2, actor($sc)) === true);
    $a = actor($accStaff);
    ap_transition($conn, $a, $id2, 'START_REVIEW');
    $m = rejected(fn() => ap_transition($conn, $a, $id2, 'APPROVE'));
    t('3 acc STAFF approve rejected', $m === 'Only the Accounting TC or manager can approve.', (string)$m);
    t('3 ticket not approved after STAFF attempt', ap_get($conn, $id2)['status'] === 'IN_REVIEW');
    $r = cgi_call($cgi, $db, $accMgr, 'create', $form, [['invoice.pdf', $PDF]]);
    t('3 acc MANAGER cannot file a request (Accounting handles, not files)', empty($r['ok']) && strpos(json_encode($r), 'cannot submit') !== false, json_encode($r));
    $r = cgi_call($cgi, $db, $sc, 'create', $form, [['invoice.pdf', $PDF]]);
    $id3 = (int)($r['id'] ?? 0);
    ap_exec($conn, 'UPDATE acc_payment_tickets SET created_by=? WHERE id=?', 'ii', (int)actor($accMgr)['user_id'], $id3); // legacy ticket filed by the manager: own-ticket guard must still hold
    t('3 legacy manager-owned ticket exists', $id3 > 0, json_encode($r));
    ap_transition($conn, actor($accStaff), $id3, 'START_REVIEW'); // a different Accounting user reviews the manager's own ticket
    $a = actor($accMgr);
    $m = rejected(fn() => ap_transition($conn, $a, $id3, 'APPROVE'));
    t('3 manager approving own ticket rejected', $m === 'You cannot process a request you submitted.' && ap_get($conn, $id3)['status'] === 'IN_REVIEW', (string)$m);
    $before = (int)ap_rows($conn, 'SELECT COUNT(*) c FROM acc_payment_tickets')[0]['c'];
    foreach (['evil.php', 'evil.exe'] as $bad) {
        $r = cgi_call($cgi, $db, $sc, 'create', $form, [[$bad, '<?php echo 1;']]);
        t("3 $bad upload rejected with user-safe message", empty($r['ok']) && ($r['kind'] ?? '') === 'user', json_encode($r));
    }
    t('3 no ticket rows added by rejected uploads', (int)ap_rows($conn, 'SELECT COUNT(*) c FROM acc_payment_tickets')[0]['c'] === $before);
    $lv = fn($u) => (actor($u) ? ordesk_module_access_level('ACCOUNTING_PAYMENTS') : '');
    t('3 access STOCK_CONTROL_VIEWER = NONE', $lv($viewer) === 'NONE', $lv($viewer));
    t('3 access RETAIL = NONE', $lv($retail) === 'NONE', $lv($retail));
    t('3 access CEO = VIEW', $lv($ceo) === 'VIEW', $lv($ceo));
    t('3 access ACCOUNTING STAFF = MANAGE', $lv($accStaff) === 'MANAGE', $lv($accStaff));
    t('3 Cash Management cannot view another dept SUBMITTED/IN_REVIEW ticket', ap_can_view($tk2, actor($cash)) === false && ap_can_view(ap_get($conn, $id2), actor($cash)) === false);
    t('3 Cash Management is not Accounting staff (is_cash only)', ($ca = actor($cash)) && $ca['is_cash'] === true && $ca['is_staff'] === false && actor($accStaff)['is_cash'] === false);
    t('3 access CASH MANAGEMENT STAFF = MANAGE', $lv($cash) === 'MANAGE', $lv($cash));
    mysqli_query($conn, "INSERT INTO ordesk_user_module_permissions (user_id,module_key,access_level) VALUES ({$cash['id']},'ACCOUNTING_PAYMENTS','NONE'),({$cash['id']},'ACCOUNTING_CASH_ADVANCE','NONE')");
    $lvCa = fn($u) => (actor($u) ? ordesk_module_access_level('ACCOUNTING_CASH_ADVANCE') : '');
    t('3 Cash Management with Custom Access NONE: payments still MANAGE, Cash Advances follows the row (NONE)', $lv($cash) === 'MANAGE' && $lvCa($cash) === 'NONE', $lv($cash) . '/' . $lvCa($cash) . ' ' . mysqli_error($conn));
    $_SESSION = ['user_id' => 7, 'role' => 'CEO', 'department' => '', 'csrf_token' => 'tok'];
    $resp = run_child($cli, ['call' => 'csrf', 'session' => ['csrf_token' => 'tok'], 'post' => []]);
    t('3 CSRF: POST without token rejected (403 message, no pass)', strpos($resp, 'Invalid security token') !== false && strpos($resp, 'CSRF_PASSED') === false, $resp);
    $resp = run_child($cli, ['call' => 'csrf', 'session' => ['csrf_token' => 'tok'], 'post' => ['csrf_token' => 'tok']]);
    t('3 CSRF: POST with valid token passes', strpos($resp, 'CSRF_PASSED') !== false, $resp);

    echo "== A3-1: own ticket block ==\n";
    $r = cgi_call($cgi, $db, $sc, 'create', $form, [['invoice.pdf', $PDF]]);
    $id4 = (int)($r['id'] ?? 0);
    ap_exec($conn, 'UPDATE acc_payment_tickets SET created_by=? WHERE id=?', 'ii', (int)actor($accStaff)['user_id'], $id4); // legacy staff-owned ticket
    t('A3-1 legacy staff-owned ticket exists', $id4 > 0, json_encode($r));
    $m = rejected(fn() => ap_transition($conn, actor($accStaff), $id4, 'START_REVIEW'));
    t('A3-1 creator START_REVIEW === own-ticket message', $m === 'You cannot process a request you submitted.' && ap_get($conn, $id4)['status'] === 'SUBMITTED', (string)$m);

    echo "== A3-2: cancel rights ==\n";
    $r = cgi_call($cgi, $db, $sc, 'create', $form, [['invoice.pdf', $PDF]]);
    $id5 = (int)($r['id'] ?? 0);
    t('A3-2 requester creates ticket', $id5 > 0, json_encode($r));
    $m = rejected(fn() => ap_transition($conn, actor($viewer), $id5, 'CANCEL'));
    t('A3-2 same-dept non-creator CANCEL === Only Accounting can do this.', $m === 'Only Accounting can do this.' && ap_get($conn, $id5)['status'] === 'SUBMITTED', (string)$m);
    $m = null;
    $e = rejected(function () use (&$m, $conn, $sc, $id5) { $m = ap_transition($conn, actor($sc), $id5, 'CANCEL'); });
    t('A3-2 creator CANCEL -> CANCELLED', $e === null && $m === 'CANCELLED' && ap_get($conn, $id5)['status'] === 'CANCELLED', (string)$e . $m);

    echo "== A3-3: double submit ==\n";
    actor($sc);
    $tok = ap_form_token();
    $n0 = (int)ap_rows($conn, 'SELECT COUNT(*) c FROM acc_payment_tickets')[0]['c'];
    $sent = [];
    for ($i = 0; $i < 2; $i++) { // mirrors accounting_payments.php:45-55
        if (!ap_form_token_use($tok)) { $sent[] = 'This request was already submitted.'; continue; }
        $r = cgi_call($cgi, $db, $sc, 'create', $form + ['form_token' => $tok], [['invoice.pdf', $PDF]]);
        ap_form_token_done($tok, (int)($r['id'] ?? 0));
        $sent[] = 'created';
    }
    $n1 = (int)ap_rows($conn, 'SELECT COUNT(*) c FROM acc_payment_tickets')[0]['c'];
    t('A3-3 same form_token twice -> exactly 1 new ticket row', $n1 - $n0 === 1 && $sent === ['created', 'This request was already submitted.'], "added=" . ($n1 - $n0) . ' ' . implode('|', $sent));
    t('A3-3 duplicate resolves to the first ticket', ap_form_token_ticket($tok) === (int)($r['id'] ?? -1) && ap_form_token_ticket($tok) > 0);
} catch (Throwable $e) {
    t('check script ran without exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    // Delete only files this run recorded in the fixture DB, then drop the fixture DB.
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




