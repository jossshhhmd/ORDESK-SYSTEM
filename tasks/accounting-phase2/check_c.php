<?php
/* V2.955 cash advance + liquidation check (C). CLI only. Fixture DB ordesk_chk_accc_<random> is created and dropped here;
   the real DB is never opened. The receipt upload runs through php-cgi (is_uploaded_file) like check_b.php. */

$root = dirname(__DIR__, 2);
$H = getenv('ORDESK_DB_HOST') ?: 'localhost';
$U = getenv('ORDESK_DB_USER') ?: 'root';
$P = getenv('ORDESK_DB_PASS') ?: '';
$PORT = (int)(getenv('ORDESK_DB_PORT') ?: 3306);

/* ---------- worker mode (php-cgi child for the multipart liquidation upload) ---------- */
if (getenv('CHK_JOB') !== false) {
    $job = json_decode(getenv('CHK_JOB'), true);
    $_SESSION = $job['session'];
    $conn = mysqli_connect($H, $U, $P, $job['db'], $PORT);
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/accounting_cash_advances.php';
    if (!function_exists('ordesk_env')) { function ordesk_env($k, $d = '') { $v = getenv($k); return ($v === false || $v === '') ? $d : $v; } }
    try {
        $out = ['ok' => true, 'res' => ca_submit_liquidation($conn, ca_actor(), (int)$job['id'], $_POST, $_FILES['files'] ?? null)];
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
    return ca_actor();
}
function liq_call($cgi, $db, array $user, $id, array $fields, array $files) {
    $b = 'chk' . bin2hex(random_bytes(8)); $body = '';
    foreach ($fields as $k => $v) $body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
    foreach ($files as [$n, $c]) $body .= "--$b\r\nContent-Disposition: form-data; name=\"files[]\"; filename=\"$n\"\r\nContent-Type: application/octet-stream\r\n\r\n$c\r\n";
    $body .= "--$b--\r\n";
    $job = ['db' => $db, 'id' => $id, 'session' => ['user_id' => $user['id'], 'email' => $user['email'], 'full_name' => $user['name'], 'role' => $user['role'], 'department' => $user['dept'], 'branch' => $user['branch'] ?? '']];
    $env = array_merge(getenv(), ['CHK_JOB' => json_encode($job), 'REDIRECT_STATUS' => '1', 'SCRIPT_FILENAME' => __FILE__, 'REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => "multipart/form-data; boundary=$b", 'CONTENT_LENGTH' => (string)strlen($body)]);
    $p = proc_open([$cgi, '-q', __FILE__], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($p)) return ['ok' => false, 'kind' => 'noproc', 'msg' => ''];
    fwrite($pipes[0], $body); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    proc_close($p);
    return preg_match('/@@(.*)@@/s', $out, $m) ? json_decode($m[1], true) : ['ok' => false, 'kind' => 'noreply', 'msg' => substr($out, 0, 300)];
}

$PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

$db = 'ordesk_chk_accc_' . bin2hex(random_bytes(4));
$admin = mysqli_connect($H, $U, $P, '', $PORT);
if (!$admin) exit("FAIL  cannot connect to MySQL\n");
$conn = null; $created = false; $mkdirs = [];
$year = date('Y'); $month = date('m');
foreach (["private_storage/accounting_cash_advances", "private_storage/accounting_cash_advances/$year", "private_storage/accounting_cash_advances/$year/$month"] as $d) if (!is_dir("$root/$d")) $mkdirs[] = "$root/$d";
$mkdirs = array_reverse($mkdirs);

try {
    mysqli_query($admin, "CREATE DATABASE `$db` CHARACTER SET utf8mb4");
    $created = true;
    $conn = mysqli_connect($H, $U, $P, $db, $PORT);
    foreach (['V2_949_accounting_payment_tickets.sql', 'V2_954_accounting_supplier_notice.sql', 'V2_955_accounting_cash_advances.sql'] as $mig) {
        mysqli_multi_query($conn, file_get_contents($root . '/migrations/' . $mig));
        while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    }
    mysqli_query($conn, "CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE')");
    $mk = function ($id, $role, $dept, $branch = '') { return ['id' => $id, 'email' => "u$id@chk.test", 'name' => "User $id", 'role' => $role, 'dept' => $dept, 'branch' => $branch]; };
    $sc = $mk(1, 'STOCK_CONTROL', 'STOCK MANAGEMENT'); $accStaff = $mk(2, 'STAFF', 'ACCOUNTING'); $accMgr = $mk(3, 'MANAGER', 'ACCOUNTING');
    $sc4 = $mk(4, 'STOCK_CONTROL', 'STOCK MANAGEMENT'); $sc5 = $mk(5, 'STOCK_CONTROL', 'STOCK MANAGEMENT');
    $hr = $mk(6, 'STAFF', 'HR'); $ceo = $mk(7, 'CEO', 'CEO'); $retail = $mk(8, 'RETAIL', 'RETAIL', 'Branch A'); $viewer = $mk(9, 'VIEWER', 'HR');
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/accounting_cash_advances.php';
    if (!function_exists('ordesk_env')) { function ordesk_env($k, $d = '') { $v = getenv($k); return ($v === false || $v === '') ? $d : $v; } }
    $GLOBALS['conn'] = $conn;
    $cgi = 'C:\xampp\php\php-cgi.exe';
    if (!is_file($cgi)) { t('php-cgi available for multipart uploads', false, $cgi); throw new RuntimeException('no php-cgi'); }
    t('V2.955 migration applied (ca_ready)', ca_ready($conn) === true);
    $base = ['amount' => '1,500', 'purpose' => 'Supplier site visit', 'needed_date' => ''];

    echo "== C-2: overdue, release cap, settlement note (runs first so the overdue CA is CA-<y>-0001) ==\n";
    $a4 = actor($sc4);
    $idA = ca_create($conn, $a4, ['amount' => '1000', 'purpose' => 'Fuel advance', 'needed_date' => ''], null);
    ca_transition($conn, actor($accMgr), $idA, 'APPROVE');
    $idB = ca_create($conn, $a4, ['amount' => '500', 'purpose' => 'Second advance filed early', 'needed_date' => ''], null);
    ca_transition($conn, actor($accMgr), $idB, 'APPROVE');
    $accA = actor($accStaff);
    $m = rejected(fn() => ca_transition($conn, $accA, $idA, 'RELEASE', '', ['released_amount' => '1000.01', 'released_at' => date('Y-m-d'), 'release_ref' => 'CV-1']));
    t('2 release > approved === Released amount cannot be more than the approved amount.', $m === 'Released amount cannot be more than the approved amount.', (string)$m);
    t('2 CA still APPROVED after rejected release', ca_get($conn, $idA)['status'] === 'APPROVED');
    ca_transition($conn, $accA, $idA, 'RELEASE', '', ['released_amount' => '1000', 'released_at' => date('Y-m-d'), 'release_ref' => 'CV-1']);
    $old = date('Y-m-d', strtotime('-20 days'));
    ca_exec($conn, 'UPDATE acc_cash_advances SET released_at=?, liquidation_due=? WHERE id=?', 'ssi', $old, date('Y-m-d', strtotime('-5 days')), $idA);
    $row = ca_get($conn, $idA);
    $ag = ca_aging_bucket($row);
    t('2 aging bucket === OVERDUE, overdue true, 20 days since', $ag['bucket'] === 'OVERDUE' && $ag['overdue'] === true && $ag['days_since'] === 20, json_encode($ag));
    $m = rejected(fn() => ca_create($conn, actor($sc4), $base, null));
    $want = 'You have an overdue cash advance (CA-' . date('Y') . '-0001). Liquidate it first.';
    t('2 create while overdue === exact overdue message', $m === $want, (string)$m);
    $m = rejected(fn() => ca_transition($conn, $accA, $idB, 'RELEASE', '', ['released_amount' => '500', 'released_at' => date('Y-m-d'), 'release_ref' => 'CV-2']));
    t('2 release of an earlier-filed CA blocked while requester is overdue', $m === 'The requester has an overdue cash advance (CA-' . date('Y') . '-0001). It must be liquidated before another is released.', (string)$m);
    t('2 blocked CA still APPROVED', ca_get($conn, $idB)['status'] === 'APPROVED');
    $m = rejected(fn() => ca_submit_liquidation($conn, actor($sc4), $idA, ['liquidated_amount' => '900', 'settlement_note' => ''], null));
    t('2 variance != 0 without note === Add a settlement note for the difference.', $m === 'Add a settlement note for the difference.', (string)$m);

    echo "== C-1: happy path with excess 500.00 ==\n";
    $a1 = actor($sc);
    $id1 = ca_create($conn, $a1, $base, null);
    t('1 created SUBMITTED', ca_get($conn, $id1)['status'] === 'SUBMITTED');
    t('1 APPROVE -> APPROVED', ca_transition($conn, actor($accMgr), $id1, 'APPROVE') === 'APPROVED');
    t('1 RELEASE -> RELEASED', ca_transition($conn, actor($accStaff), $id1, 'RELEASE', '', ['released_amount' => '1500', 'released_at' => date('Y-m-d'), 'release_ref' => 'CV-2']) === 'RELEASED');
    $note = 'Returned PHP 500.00 unused cash to the cashier.';
    $r = liq_call($cgi, $db, $sc, $id1, ['liquidated_amount' => '1000.00', 'settlement_note' => $note], [['receipt.pdf', $PDF]]);
    t('1 liquidation submitted with receipt', !empty($r['ok']) && ($r['res'] ?? '') === 'LIQ_SUBMITTED', json_encode($r));
    t('1 APPROVE_LIQ -> CLOSED', ca_transition($conn, actor($accMgr), $id1, 'APPROVE_LIQ') === 'CLOSED');
    $c = ca_get($conn, $id1);
    t('1 final CLOSED, settlement note stored, liquidated 1000.00', $c['status'] === 'CLOSED' && $c['settlement_note'] === $note && $c['liquidated_amount'] === '1000.00', json_encode([$c['status'], $c['settlement_note'], $c['liquidated_amount']]));
    t('1 variance === +500.00 (50000 centavos)', ca_variance($c['released_amount'], $c['liquidated_amount']) === 50000);
    $acts = array_column(ca_logs($conn, $id1), 'action');
    t('1 log rows: CREATE, APPROVE, RELEASE, LIQ_SUBMIT, APPROVE_LIQ (5 rows)', $acts === ['CREATE', 'APPROVE', 'RELEASE', 'LIQ_SUBMIT', 'APPROVE_LIQ'], implode(',', $acts));

    echo "== C-3: permissions ==\n";
    $id3 = ca_create($conn, actor($sc), $base, null);
    ca_transition($conn, actor($accMgr), $id3, 'APPROVE');
    $m = rejected(fn() => ca_transition($conn, actor($sc), $id3, 'RELEASE', '', ['released_amount' => '1500', 'released_at' => date('Y-m-d'), 'release_ref' => 'X']));
    t('3 requester RELEASE blocked by own-request guard', $m === 'You cannot process a request you submitted.', (string)$m);
    $m = rejected(fn() => ca_transition($conn, actor($sc5), $id3, 'RELEASE', '', ['released_amount' => '1500', 'released_at' => date('Y-m-d'), 'release_ref' => 'X']));
    t('3 same-dept colleague RELEASE === Only Accounting can do this.', $m === 'Only Accounting can do this.', (string)$m);
    $c3 = ca_get($conn, $id3);
    t('3 other-dept (HR) ca_can_view false; same-dept true', ca_can_view($c3, actor($hr)) === false && ca_can_view($c3, actor($sc5)) === true);
    actor($retail); $lr = ordesk_module_access_level('ACCOUNTING_CASH_ADVANCE');
    actor($viewer); $lv = ordesk_module_access_level('ACCOUNTING_CASH_ADVANCE');
    t('3 RETAIL and VIEWER access level === NONE', $lr === 'NONE' && $lv === 'NONE', "$lr/$lv");
    actor($ceo); $lc = ordesk_module_access_level('ACCOUNTING_CASH_ADVANCE');
    t('3 CEO access level === VIEW', $lc === 'VIEW', $lc);
} catch (Throwable $e) {
    t('check script ran without exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if ($conn) {
        $res = @mysqli_query($conn, 'SELECT stored_path FROM acc_cash_advance_files');
        while ($res && ($row = mysqli_fetch_row($res))) @unlink($root . '/' . $row[0]);
    }
    foreach ($mkdirs as $d) @rmdir($d);
    if ($created) mysqli_query($admin, "DROP DATABASE `$db`");
    $left = mysqli_query($admin, "SHOW DATABASES LIKE '$db'");
    echo ($left && mysqli_num_rows($left) === 0 ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n");
}
echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
