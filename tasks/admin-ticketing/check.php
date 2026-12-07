<?php
/* V2.1013 Admin Ticketing check (PLAN T9). CLI only. Fixture DB ordesk_chk_adt_<random> is created and dropped here;
   the real DB is never opened. Uploads run through php-cgi because move_uploaded_file() only accepts files PHP
   itself received in a multipart request. Any file written under private_storage/admin_tickets is removed at the end. */

$root = dirname(__DIR__, 2);
$H = getenv('ORDESK_DB_HOST') ?: 'localhost';
$U = getenv('ORDESK_DB_USER') ?: 'root';
$P = getenv('ORDESK_DB_PASS') ?: '';
$PORT = (int)(getenv('ORDESK_DB_PORT') ?: 3306);

/* ---------- worker mode (child process: php-cgi, one real multipart save) ---------- */
if (getenv('CHK_JOB') !== false) {
    $job = json_decode(getenv('CHK_JOB'), true);
    $_SESSION = $job['session'];
    $conn = mysqli_connect($H, $U, $P, $job['db'], $PORT);
    $GLOBALS['conn'] = $conn;
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/admin_tickets.php';
    try {
        $out = ['ok' => true, 'id' => adt_save($conn, adt_actor(), (int)$job['id'], $_POST, $_FILES['items'] ?? null, (bool)$job['send'])];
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
    return adt_actor();
}
function sess(array $u) {
    return ['user_id' => $u['id'], 'email' => $u['email'], 'full_name' => $u['name'], 'role' => $u['role'], 'department' => $u['dept'], 'branch' => $u['branch'] ?? ''];
}
/** adt_save through php-cgi with a real multipart upload. $fields name=>value, $files list of [fieldname, filename, content]. */
function cgi_save($cgi, $db, array $user, $id, $send, array $fields, array $files) {
    $b = 'chk' . bin2hex(random_bytes(8)); $body = '';
    foreach ($fields as $k => $v) $body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
    foreach ($files as $f) $body .= "--$b\r\nContent-Disposition: form-data; name=\"{$f[0]}\"; filename=\"{$f[1]}\"\r\nContent-Type: application/octet-stream\r\n\r\n{$f[2]}\r\n";
    $body .= "--$b--\r\n";
    $env = array_merge(getenv(), ['CHK_JOB' => json_encode(['db' => $db, 'id' => $id, 'send' => $send, 'session' => sess($user)]), 'REDIRECT_STATUS' => '1', 'SCRIPT_FILENAME' => __FILE__,
        'REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => "multipart/form-data; boundary=$b", 'CONTENT_LENGTH' => (string)strlen($body)]);
    $p = proc_open([$cgi, '-q', __FILE__], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($p)) return ['ok' => false, 'kind' => 'noproc', 'msg' => ''];
    fwrite($pipes[0], $body); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    proc_close($p);
    return preg_match('/@@(.*)@@/s', $out, $m) ? json_decode($m[1], true) : ['ok' => false, 'kind' => 'noreply', 'msg' => substr($out, 0, 300)];
}
/** $rows = [[name, amount], ...] -> [fields, files] with a PDF picture + receipt for every row. */
function item_form(array $rows, $type, $pdf) {
    $fields = ['ticket_type' => $type]; $files = [];
    foreach ($rows as $i => $r) {
        $fields["items[$i][name]"] = $r[0]; $fields["items[$i][amount]"] = $r[1];
        $files[] = ["items[$i][photo]", "pic$i.pdf", $pdf]; $files[] = ["items[$i][receipt]", "rec$i.pdf", $pdf];
    }
    return [$fields, $files];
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
$PNG = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$store = "$root/private_storage/admin_tickets";
$filesBefore = files_under($store);
$db = 'ordesk_chk_adt_' . bin2hex(random_bytes(4));
$admin = mysqli_connect($H, $U, $P, '', $PORT);
if (!$admin) exit("FAIL  cannot connect to MySQL\n");
$conn = null; $created = false; $mkdirs = [];
$year = date('Y'); $month = date('m');
foreach (["private_storage/admin_tickets", "private_storage/admin_tickets/$year", "private_storage/admin_tickets/$year/$month"] as $d) if (!is_dir("$root/$d")) $mkdirs[] = "$root/$d";
$mkdirs = array_reverse($mkdirs);

try {
    mysqli_query($admin, "CREATE DATABASE `$db` CHARACTER SET utf8mb4");
    $created = true;
    $conn = mysqli_connect($H, $U, $P, $db, $PORT);
    $import = function () use ($conn, $root) {
        mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_1013_admin_tickets.sql'));
        $err = '';
        do { if (mysqli_errno($conn)) $err = mysqli_error($conn); } while (mysqli_more_results($conn) && mysqli_next_result($conn));
        if (mysqli_errno($conn)) $err = mysqli_error($conn);
        return $err;
    };
    $e1 = $import(); $e2 = $import();
    t('0 migration imports with no error', $e1 === '', $e1);
    t('0 migration imports a second time with no error', $e2 === '', $e2);
    t('0 sequence row still single after 2 imports', (int)mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM admin_ticket_seq'))[0] === 1);
    mysqli_query($conn, "CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE', branch VARCHAR(30) NULL, sc_tag VARCHAR(40) NULL) COLLATE utf8mb4_unicode_ci"); // live users table is unicode_ci; the ADT tables are general_ci (collation-clash regression)
    $mk = function ($id, $role, $dept, $branch = '') { return ['id' => $id, 'email' => "u$id@chk.test", 'name' => "User $id", 'role' => $role, 'dept' => $dept, 'branch' => $branch]; };
    $adlX = $mk(10, 'STAFF', 'ADL'); $adlY = $mk(11, 'STAFF', 'ADL');
    $adminOff = $mk(12, 'STAFF', 'ADMIN OFFICE'); $sysAdmin = $mk(13, 'ADMIN', 'MIS'); $ho = $mk(14, 'STAFF', 'MIS');
    $a1 = $mk(20, 'RETAIL', 'RETAIL', 'MM1-A'); $a2 = $mk(21, 'RETAIL', 'RETAIL', 'MM1-A');
    $b1 = $mk(22, 'RETAIL', 'RETAIL', 'MM1-B'); $c1 = $mk(23, 'RETAIL', 'RETAIL', 'MM1-C');
    $custom = $mk(30, 'STAFF', 'MIS'); $ceo = $mk(31, 'CEO', '');
    foreach ([$adlX, $adlY, $adminOff, $sysAdmin, $ho, $a1, $a2, $b1, $c1, $custom, $ceo] as $u) {
        mysqli_query($conn, sprintf("INSERT INTO users (id,full_name,email,department,role,branch) VALUES (%d,'%s','%s','%s','%s','%s')", $u['id'], $u['name'], $u['email'], $u['dept'], $u['role'], $u['branch']));
    }
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/security.php';
    require_once $root . '/helpers/ceo_approvals.php';
    require_once $root . '/helpers/admin_tickets.php';
    require_once $root . '/helpers/live_notifications.php';
    $GLOBALS['conn'] = $conn;
    $cgi = 'C:\xampp\php\php-cgi.exe';
    if (!is_file($cgi)) { t('php-cgi available for multipart uploads', false, $cgi); throw new RuntimeException('no php-cgi'); }
    t('fixture has all 6 tables (adt_ready)', adt_ready($conn));
    $acting = fn() => ['ordesk_admin_mode' => 1, 'ordesk_admin_actor' => ['user_id' => 13, 'email' => $sysAdmin['email']]];
    $get = fn($id) => adt_get($conn, $id);
    $status = fn($id) => $get($id)['status'] ?? '';
    $logN = fn($id, $act) => (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_ticket_logs WHERE ticket_id=? AND action=?', 'is', $id, $act)[0]['c'];
    $bell = function (array $u) use ($conn) {
        actor($u);
        $f = ordesk_collect_live_notifications($conn, 500);
        return array_values(array_filter($f['items'], fn($i) => $i['module'] === 'ADMIN_TICKETS'));
    };
    $bellAdl = fn(array $u, $id) => count(array_filter($bell($u), fn($i) => intval($i['record_id']) === $id && $i['kind'] === 'ADT_ADL'));
    $itemsOf = fn($id) => array_map(fn($i) => ['id' => (int)$i['id'], 'name' => $i['item_name'], 'amount' => $i['amount']], $get($id)['items']);

    echo "== Scenario 1: Branch Approval ==\n";
    actor($sysAdmin);
    adt_save_assignments($conn, adt_actor(), 10, ['MM1-A']);
    adt_save_assignments($conn, adt_actor(), 11, ['MM1-B']);
    t('1 MM1-A owned by ADL X, MM1-B by ADL Y', adt_adl_for_branch($conn, 'MM1-A') === 10 && adt_adl_for_branch($conn, 'MM1-B') === 11);
    [$f, $files] = item_form([['Laptop', '100'], ['Printer', '250.50'], ['Router', '49.50']], 'APPROVAL', $PDF);
    $r = cgi_save($cgi, $db, $a1, 0, true, $f, $files);
    t('1 Branch A sends 3-item Approval with pictures + receipts', !empty($r['ok']), json_encode($r));
    $T1 = (int)($r['id'] ?? 0); $row = $get($T1);
    t('1 ticket ADT-0001, PENDING_ADL, owner ADL X, 3 items, 6 files', $row && $row['ticket_no'] === 'ADT-0001' && $row['status'] === 'PENDING_ADL' && (int)$row['adl_user_id'] === 10 && count($row['items']) === 3 && (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_ticket_files WHERE ticket_id=?', 'i', $T1)[0]['c'] === 6, json_encode($row));
    t('1 total = sum of items (400.00)', $row && $row['total_amount'] === '400.00', (string)($row['total_amount'] ?? ''));
    [$f, $files] = item_form([['Chair', '75']], 'APPROVAL', $PDF);
    $r = cgi_save($cgi, $db, $b1, 0, true, $f, $files);
    $T3 = (int)($r['id'] ?? 0);
    t('1 Branch B sends an Approval, owner ADL Y', !empty($r['ok']) && (int)($get($T3)['adl_user_id'] ?? 0) === 11, json_encode($r));
    t('1 bell: ADL X gets 1 item for ticket A, ADL Y gets 0', $bellAdl($adlX, $T1) === 1 && $bellAdl($adlY, $T1) === 0, $bellAdl($adlX, $T1) . '/' . $bellAdl($adlY, $T1));
    t('1 bell: ADL X total = 1 (not B ticket), ADL Y total = 1 (B ticket only)', count($bell($adlX)) === 1 && count($bell($adlY)) === 1 && $bellAdl($adlY, $T3) === 1 && $bellAdl($adlX, $T3) === 0);
    t('1 bell: Admin office, requester and other branch get no ADL item for ticket A', $bellAdl($adminOff, $T1) === 0 && $bellAdl($a1, $T1) === 0 && $bellAdl($b1, $T1) === 0);
    t('1 ADL X sees ticket A in the ADL list, ADL Y does not', in_array($T1, array_map('intval', array_column(adt_list($conn, actor($adlX), 'adl'), 'id')), true) && !in_array($T1, array_map('intval', array_column(adt_list($conn, actor($adlY), 'adl'), 'id')), true));
    t('1 ADL Y cannot decide ticket A', rejected(fn() => adt_decide($conn, actor($adlY), $T1, 'ADL_APPROVE', '', '')) === 'You cannot take this action on this ticket.');
    t('1 ADL revision without remarks refused', rejected(fn() => adt_decide($conn, actor($adlX), $T1, 'ADL_REVISION', '', '')) !== null && $status($T1) === 'PENDING_ADL');
    adt_decide($conn, actor($adlX), $T1, 'ADL_REVISION', 'Attach a clearer picture', '');
    $row = $get($T1);
    t('1 ADL revision -> FOR_REVISION, revision_by ADL, remarks kept', $row['status'] === 'FOR_REVISION' && $row['revision_by'] === 'ADL' && $row['last_remarks'] === 'Attach a clearer picture');
    t('1 other branch cannot resend it', rejected(fn() => adt_save($conn, actor($b1), $T1, ['items' => $itemsOf($T1)], null, true)) === ADT_STALE);
    adt_save($conn, actor($a2), $T1, ['items' => $itemsOf($T1)], null, true); // same-branch colleague resends, existing files kept
    $row = $get($T1);
    t('1 resend after ADL revision returns to ADL X (PENDING_ADL, adl X, number kept)', $row['status'] === 'PENDING_ADL' && (int)$row['adl_user_id'] === 10 && $row['ticket_no'] === 'ADT-0001' && $row['revision_by'] === null, json_encode([$row['status'], $row['adl_user_id'], $row['revision_by']]));
    t('1 resend kept all 6 files', (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_ticket_files WHERE ticket_id=?', 'i', $T1)[0]['c'] === 6);
    adt_decide($conn, actor($adlX), $T1, 'ADL_APPROVE', '', '');
    $row = $get($T1);
    t('1 ADL X approve -> PENDING_ADMIN with ADL name', $row['status'] === 'PENDING_ADMIN' && $row['adl_name'] === 'User 10' && $row['adl_at'] !== null);
    t('1 double ADL Approve is stale and changes once', rejected(fn() => adt_decide($conn, actor($adlX), $T1, 'ADL_APPROVE', '', '')) === ADT_STALE && $logN($T1, 'ADL_APPROVE') === 1);
    t('1 bell: Admin office rings once for ticket A, ADL X no longer', count(array_filter($bell($adminOff), fn($i) => intval($i['record_id']) === $T1 && $i['kind'] === 'ADT_ADMIN')) === 1 && $bellAdl($adlX, $T1) === 0);
    adt_decide($conn, actor($adminOff), $T1, 'ADMIN_REVISION', 'Amount for the router is not final', '');
    $row = $get($T1);
    t('1 Admin revision -> FOR_REVISION, revision_by ADMIN', $row['status'] === 'FOR_REVISION' && $row['revision_by'] === 'ADMIN');
    $edit = $itemsOf($T1); $edit[1]['amount'] = '300';
    adt_save($conn, actor($a1), $T1, ['items' => $edit], null, true);
    $row = $get($T1);
    t('1 resend after Admin revision goes straight to PENDING_ADMIN (no ADL)', $row['status'] === 'PENDING_ADMIN' && (int)$row['adl_user_id'] === 10 && $bellAdl($adlX, $T1) === 0, $row['status']);
    t('1 total = sum after edit (449.50)', $row['total_amount'] === '449.50' && abs(array_sum(array_column($row['items'], 'amount')) - 449.5) < 0.001, (string)$row['total_amount']);
    adt_decide($conn, actor($adminOff), $T1, 'ADMIN_APPROVE', '', '');
    $row = $get($T1);
    t('1 Admin approve -> APPROVED with admin name', $row['status'] === 'APPROVED' && (int)$row['admin_by'] === 12 && $row['admin_name'] === 'User 12');
    t('1 double Admin Approve is stale and changes once', rejected(fn() => adt_decide($conn, actor($adminOff), $T1, 'ADMIN_APPROVE', '', '')) === ADT_STALE && $logN($T1, 'ADMIN_APPROVE') === 1);
    [$f, $files] = item_form([['Desk', '500']], 'APPROVAL', $PDF);
    $r = cgi_save($cgi, $db, $a1, 0, true, $f, $files);
    $T2 = (int)($r['id'] ?? 0);
    t('1 second Branch A ticket is PENDING_ADL for X', !empty($r['ok']) && $status($T2) === 'PENDING_ADL' && (int)$get($T2)['adl_user_id'] === 10, json_encode($r));
    actor($sysAdmin);
    adt_save_assignments($conn, adt_actor(), 11, ['MM1-A', 'MM1-B']);
    t('1 reassign: MM1-A now ADL Y', adt_adl_for_branch($conn, 'MM1-A') === 11 && adt_adl_for_branch($conn, 'MM1-B') === 11);
    t('1 reassign moved the PENDING_ADL ticket to Y (one ADL_REASSIGN log)', (int)$get($T2)['adl_user_id'] === 11 && $logN($T2, 'ADL_REASSIGN') === 1);
    t('1 reassign left the APPROVED ticket and Branch B ticket untouched', (int)$get($T1)['adl_user_id'] === 10 && $get($T1)['status'] === 'APPROVED' && $logN($T1, 'ADL_REASSIGN') === 0 && (int)$get($T3)['adl_user_id'] === 11 && $logN($T3, 'ADL_REASSIGN') === 0);
    t('1 bell follows the move: ADL Y rings for T2, ADL X does not', $bellAdl($adlY, $T2) === 1 && $bellAdl($adlX, $T2) === 0);

    echo "== Scenario 2: H.O + Booking ==\n";
    [$f, $files] = item_form([['Monitor', '1200']], 'APPROVAL', $PDF);
    $r = cgi_save($cgi, $db, $ho, 0, true, $f, $files);
    $H1 = (int)($r['id'] ?? 0); $row = $get($H1);
    t('2 H.O approval goes straight to PENDING_ADMIN (no ADL)', !empty($r['ok']) && $row['status'] === 'PENDING_ADMIN' && $row['requester_type'] === 'HO' && $row['adl_user_id'] === null, json_encode($r));
    t('2 ADL X cannot decide the H.O ticket', rejected(fn() => adt_decide($conn, actor($adlX), $H1, 'ADL_APPROVE', '', '')) !== null);
    adt_decide($conn, actor($adminOff), $H1, 'ADMIN_APPROVE', '', '');
    t('2 Admin approves the H.O approval', $status($H1) === 'APPROVED');
    $bk = ['ticket_type' => 'BOOKING', 'contact_person' => 'Juan Cruz', 'contact_number' => '0917 123 4567', 'drop_pin_url' => 'https://maps.example.com/p/1'];
    $B1 = adt_save($conn, actor($ho), 0, $bk, null, true);
    t('2 H.O booking sent -> PENDING_ADMIN', $status($B1) === 'PENDING_ADMIN');
    t('2 Booked without tracking refused (empty and 2 chars)', rejected(fn() => adt_decide($conn, actor($adminOff), $B1, 'BOOKED', '', '')) !== null && rejected(fn() => adt_decide($conn, actor($adminOff), $B1, 'BOOKED', '', 'ab')) !== null && $status($B1) === 'PENDING_ADMIN');
    t('2 Approve on a Booking refused (type)', rejected(fn() => adt_decide($conn, actor($adminOff), $B1, 'ADMIN_APPROVE', '', '')) === 'This action does not apply to this ticket type.');
    t('2 Reject without remarks refused (empty and 2 chars)', rejected(fn() => adt_decide($conn, actor($adminOff), $B1, 'ADMIN_REJECT', '', '')) !== null && rejected(fn() => adt_decide($conn, actor($adminOff), $B1, 'ADMIN_REJECT', 'no', '')) !== null && $status($B1) === 'PENDING_ADMIN');
    adt_decide($conn, actor($adminOff), $B1, 'BOOKED', '', 'TRK-12345');
    $row = $get($B1);
    t('2 Booked with tracking -> BOOKED, tracking saved', $row['status'] === 'BOOKED' && $row['tracking_no'] === 'TRK-12345');
    $fin = fn($id, array $u) => (function ($a) use ($id) { $r = adt_get($GLOBALS['conn'], $id); return adt_can_adl($r, $a) || adt_can_admin($r, $a) || adt_can_edit($r, $a) || adt_can_cancel($r, $a); })(actor($u));
    t('2 final BOOKED has no actions for requester, ADL, Admin', !$fin($B1, $ho) && !$fin($B1, $adlX) && !$fin($B1, $adminOff));
    t('2 any decision on a final ticket is stale', rejected(fn() => adt_decide($conn, actor($adminOff), $B1, 'ADMIN_REJECT', 'too late now', '')) === ADT_STALE && rejected(fn() => adt_decide($conn, actor($adminOff), $H1, 'ADMIN_REVISION', 'too late now', '')) === ADT_STALE);
    t('2 final APPROVED approval has no actions', !$fin($H1, $ho) && !$fin($H1, $adminOff) && !$fin($T1, $a1) && !$fin($T1, $adminOff));
    $B2 = adt_save($conn, actor($ho), 0, $bk, null, true);
    adt_decide($conn, actor($adminOff), $B2, 'ADMIN_REJECT', 'Not allowed today', '');
    t('2 Reject with remarks -> REJECTED, final has no actions', $status($B2) === 'REJECTED' && !$fin($B2, $ho) && !$fin($B2, $adminOff));
    t('2 Branch booking needs a pickup location, then goes straight to Admin', rejected(fn() => adt_save($conn, actor($a1), 0, $bk, null, true)) === 'Enter the pickup location (up to 255 characters).'
        && $status(adt_save($conn, actor($a1), 0, $bk + ['pickup_location' => 'Branch counter'], null, true)) === 'PENDING_ADMIN');
    t('2 bad contact number refused; empty pin refused; plain-text pin accepted', rejected(fn() => adt_save($conn, actor($ho), 0, ['contact_number' => 'abc'] + $bk, null, true)) !== null && rejected(fn() => adt_save($conn, actor($ho), 0, ['drop_pin_url' => ''] + $bk, null, true)) !== null && adt_save($conn, actor($ho), 0, ['drop_pin_url' => 'H.O'] + $bk, null, false) > 0);

    echo "== Scenario 3: Permissions ==\n";
    $PA = $get($T1); $fileA = (int)ap_rows($conn, 'SELECT id FROM admin_ticket_files WHERE ticket_id=? LIMIT 1', 'i', $T1)[0]['id'];
    $canFile = fn(array $u) => adt_can_view(adt_get($GLOBALS['conn'], (int)adt_file($GLOBALS['conn'], $fileA)['ticket_id']), actor($u));
    t('3 Branch A (same branch) can open ticket A, its file, and the form', adt_can_view($get($T1), actor($a2)) && $canFile($a2) && adt_can_form($get($T1), actor($a2)));
    t('3 Branch B blocked from ticket A view, file, form, edit and list', !adt_can_view($get($T1), actor($b1)) && !$canFile($b1) && !adt_can_form($get($T1), actor($b1)) && !adt_can_edit($get($T1), actor($b1)) && !in_array($T1, array_map('intval', array_column(adt_list($conn, actor($b1), 'mine'), 'id')), true));
    t('3 ADL Y adl list excludes ticket A', !in_array($T1, array_map('intval', array_column(adt_list($conn, actor($adlY), 'adl'), 'id')), true));
    $D = adt_save($conn, actor($a1), 0, ['ticket_type' => 'APPROVAL', 'items' => [['name' => 'Draft item', 'amount' => '10']]], null, false);
    $dr = $get($D);
    t('3 draft saved without a ticket number, status DRAFT', $dr['status'] === 'DRAFT' && $dr['ticket_no'] === null);
    t('3 draft visible to its creator only', adt_can_view($dr, actor($a1)) && !adt_can_view($dr, actor($a2)) && !adt_can_view($dr, actor($adminOff)) && !adt_can_view($dr, actor($sysAdmin)) && !adt_can_view($dr, actor($adlX)));
    t('3 draft not in a colleague or admin list', !in_array($D, array_map('intval', array_column(adt_list($conn, actor($a2), 'mine'), 'id')), true) && !in_array($D, array_map('intval', array_column(adt_list($conn, actor($adminOff), 'queue'), 'id')), true) && in_array($D, array_map('intval', array_column(adt_list($conn, actor($a1), 'mine'), 'id')), true));
    t('3 colleague cannot edit or delete the draft', rejected(fn() => adt_delete_draft($conn, actor($a2), $D)) === ADT_STALE && rejected(fn() => adt_save($conn, actor($a2), $D, ['items' => []], null, false)) === ADT_STALE);
    adt_delete_draft($conn, actor($a1), $D);
    t('3 creator deletes the draft (rows gone)', $get($D) === null && (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_ticket_items WHERE ticket_id=?', 'i', $D)[0]['c'] === 0);
    // System Admin + acting mode
    $pa = adt_save($conn, actor($ho), 0, $bk, null, true); // PENDING_ADMIN booking
    $pl = $T2; // PENDING_ADL owned by ADL Y after the reassign
    t('3 System Admin cannot create or decide', !adt_can_create(actor($sysAdmin)) && rejected(fn() => adt_save($conn, actor($sysAdmin), 0, $bk, null, true)) === 'Your account cannot create admin tickets.'
        && rejected(fn() => adt_decide($conn, actor($sysAdmin), $pa, 'BOOKED', '', 'TRK-999')) === 'You cannot take this action on this ticket.'
        && rejected(fn() => adt_decide($conn, actor($sysAdmin), $pl, 'ADL_APPROVE', '', '')) === 'You cannot take this action on this ticket.');
    t('3 System Admin can view tickets and the queue (read only)', adt_can_view($get($T1), actor($sysAdmin)) && adt_can_queue(actor($sysAdmin)));
    t('3 acting as ADL decides as that ADL (V2.1013 John 2026-12-07)', adt_can_adl($get($pl), actor($adlY, $acting())) && adt_decide($conn, actor($adlY, $acting()), $pl, 'ADL_APPROVE', '', '') !== false && $status($pl) === 'PENDING_ADMIN');
    t('3 acting as Admin Office books as that user', adt_can_admin($get($pa), actor($adminOff, $acting())) && adt_decide($conn, actor($adminOff, $acting()), $pa, 'BOOKED', '', 'TRK-999') !== false && $status($pa) === 'BOOKED');
    $pc = adt_save($conn, actor($ho, $acting()), 0, $bk, null, true);
    t('3 acting as a requester creates, sends and cancels', adt_can_create(actor($ho, $acting())) && $status($pc) === 'PENDING_ADMIN' && adt_cancel($conn, actor($ho, $acting()), $pc) !== false && $status($pc) === 'CANCELLED');
    // assignments
    foreach ([['ADL X', $adlX, []], ['Admin Office', $adminOff, []], ['H.O', $ho, []], ['acting System Admin', $sysAdmin, $acting()]] as [$nm, $u, $x]) {
        t("3 $nm cannot save assignments", rejected(fn() => adt_save_assignments($conn, actor($u, $x), 10, ['MM1-C'])) === 'Only the System Admin can change ADL branch assignments.');
    }
    t('3 assignments unchanged after refused saves', adt_adl_for_branch($conn, 'MM1-C') === null && adt_adl_for_branch($conn, 'MM1-A') === 11);
    t('3 System Admin: unknown branch and non-ADL user refused', rejected(fn() => adt_save_assignments($conn, actor($sysAdmin), 10, ['NOPE'])) === 'Choose valid branches only.' && rejected(fn() => adt_save_assignments($conn, actor($sysAdmin), 14, ['MM1-C'])) === 'Choose a valid ADL user.');
    // no ADL
    $nC = (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_tickets')[0]['c'];
    t('3 branch with no ADL refused, nothing saved', rejected(fn() => adt_save($conn, actor($c1), 0, ['ticket_type' => 'APPROVAL', 'items' => [['name' => 'Fan', 'amount' => '20']]], null, true)) === 'Your branch has no ADL assigned yet. Ask System Admin.' && (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_tickets')[0]['c'] === $nC);
    // uploads
    $nRows = fn() => (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_tickets')[0]['c'];
    $nFiles = fn() => count(files_under($store));
    $before = $nRows(); $fb = $nFiles();
    $many = []; for ($i = 0; $i < 11; $i++) $many[] = ["Item $i", '5'];
    [$f, $files] = item_form($many, 'APPROVAL', $PDF);
    $r = cgi_save($cgi, $db, $a1, 0, true, $f, array_slice($files, 0, 6));
    t('3 11th item refused, no row, no file', empty($r['ok']) && ($r['kind'] ?? '') === 'user' && ($r['msg'] ?? '') === 'Add at most 10 items.' && $nRows() === $before && $nFiles() === $fb, json_encode($r));
    foreach ([['PNG', 'x.png', $PNG], ['DOCX', 'x.docx', zip_bytes('word/document.xml')]] as [$nm, $fn, $bytes]) {
        [$f, $files] = item_form([['Table', '10'], ['Lamp', '20']], 'APPROVAL', $PDF);
        $files[2] = ['items[1][photo]', $fn, $bytes]; // item 0 files are valid and saved first, then item 1 fails: they must be cleaned up
        $r = cgi_save($cgi, $db, $a1, 0, true, $f, $files);
        t("3 $nm picture refused with a user-safe message, no row, no leftover file", empty($r['ok']) && ($r['kind'] ?? '') === 'user' && $nRows() === $before && $nFiles() === $fb, json_encode($r));
    }
    [$f, $files] = item_form([['Table', '10']], 'APPROVAL', $PDF);
    $files[1] = ['items[0][receipt]', 'x.docx', zip_bytes('word/document.xml')];
    $r = cgi_save($cgi, $db, $a1, 0, true, $f, $files);
    t('3 DOCX receipt refused, nothing left behind', empty($r['ok']) && ($r['kind'] ?? '') === 'user' && $nRows() === $before && $nFiles() === $fb, json_encode($r));
    [$f, $files] = item_form([['Table', '10']], 'APPROVAL', $PDF);
    $r = cgi_save($cgi, $db, $a1, 0, true, $f, array_slice($files, 0, 1));
    t('3 Send with a missing receipt refused, nothing left behind', empty($r['ok']) && ($r['kind'] ?? '') === 'user' && $nRows() === $before && $nFiles() === $fb, json_encode($r));
    $m = rejected(fn() => adt_save($conn, actor($a1), 0, ['ticket_type' => 'APPROVAL', 'items' => [['name' => 'X', 'amount' => '5']]], null, true));
    t('3 item name under 2 characters refused', $m === 'Enter each item name (2 to 150 characters).', (string)$m);
    // Custom Access
    ordesk_access_ensure_schema($conn);
    mysqli_query($conn, "INSERT INTO ordesk_user_module_permissions (user_id,module_key,access_level) VALUES (30,'CHARGES','VIEW'),(30,'AUDIT','NONE')");
    actor($custom);
    t('3 Custom Access user (module rows present) keeps ADMIN_TICKETS = MANAGE', ordesk_module_access_level('ADMIN_TICKETS') === 'MANAGE', (string)ordesk_module_access_level('ADMIN_TICKETS'));
    actor($sysAdmin);
    t('3 System Admin ADMIN_TICKETS = VIEW (read only), CEO_APPROVALS unchanged = VIEW', ordesk_module_access_level('ADMIN_TICKETS') === 'VIEW' && ordesk_module_access_level('CEO_APPROVALS') === 'VIEW');
    actor($ho);
    t('3 plain staff ADMIN_TICKETS = MANAGE, CEO_APPROVALS = MANAGE', ordesk_module_access_level('ADMIN_TICKETS') === 'MANAGE' && ordesk_module_access_level('CEO_APPROVALS') === 'MANAGE');
    $opts = adt_branch_options($conn);
    t('3 branch options load with mixed collations (users unicode_ci vs new table)', in_array('MM1-A', $opts, true) && in_array('MM1-B', $opts, true));
    t('3 adl setup loaders all work', is_array(adt_adl_users($conn)) && is_array(adt_assignments($conn)) && is_array(adt_pending_by_branch($conn)));
    // Ultron LOW fixes: scope by user type, no self-approval
    $leftover = $mk(40, 'STAFF', 'MIS', 'MM1-A');   // head-office user with a stale branch in the session
    $hoDeptBranch = $mk(41, 'RETAIL', 'MIS', 'MM1-X'); // branch user whose department equals an HO department
    $adminOff2 = $mk(42, 'STAFF', 'ADMIN OFFICE');
    t('3 HO user with a stale branch cannot see a BRANCH ticket', !adt_can_view($get($T1), actor($leftover)) && !adt_can_edit($get($T1), actor($leftover)));
    t('3 branch user whose dept equals an HO dept cannot see the HO ticket', !adt_can_view($get($H1), actor($hoDeptBranch)));
    t('3 mine list follows the same user-type scope', !in_array($T1, array_column(adt_list($conn, actor($leftover), 'mine'), 'id')) && !in_array($H1, array_column(adt_list($conn, actor($hoDeptBranch), 'mine'), 'id')) && in_array($H1, array_column(adt_list($conn, actor($ho), 'mine'), 'id')) && in_array($T1, array_column(adt_list($conn, actor($a1), 'mine'), 'id')));
    $own = adt_save($conn, actor($adminOff), 0, $bk, null, true);
    t('3 Admin Office user cannot decide their own ticket, a colleague can', !adt_can_admin($get($own), actor($adminOff)) && adt_can_admin($get($own), actor($adminOff2))
        && rejected(fn() => adt_decide($conn, actor($adminOff), $own, 'BOOKED', '', 'TRK-OWN1')) === 'You cannot take this action on this ticket.' && $status($own) === 'PENDING_ADMIN');
    adt_decide($conn, actor($adminOff2), $own, 'BOOKED', '', 'TRK-OWN2');
    t('3 colleague books it', $status($own) === 'BOOKED');
    t('3 stale-branch user gets no bell rows for the BRANCH ticket', !array_filter(adt_live_notifications($conn, ['user_id' => 40, 'is_admin' => false, 'is_branch' => false, 'branch' => 'MM1-A', 'department' => 'MIS', 'is_adl' => false, 'is_admin_office' => false]), fn($i) => strpos(json_encode($i), (string)$get($T1)['ticket_no']) !== false));
    // LGT unchanged
    actor($ceo);
    $lf = ordesk_collect_live_notifications($conn, 500);
    t('3 LGT bell + ceo helpers still load unchanged (bell returns, no Admin Tickets items for LGT)', is_array($lf['items'] ?? null) && function_exists('ca_can_decide') && function_exists('ca_actor') && !array_filter($lf['items'], fn($i) => $i['module'] === 'ADMIN_TICKETS'));
    t('3 ordesk_notification_permission_module maps ADMIN_TICKETS', function_exists('ordesk_notification_permission_module') && ordesk_notification_permission_module('ADMIN_TICKETS') === 'ADMIN_TICKETS');
} catch (Throwable $e) {
    t('check script ran without exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    // Remove every file this run added under private_storage/admin_tickets, then empty dirs it created, then drop the fixture DB.
    foreach (array_diff(files_under($store), $filesBefore) as $f) @unlink($f);
    foreach ($mkdirs as $d) @rmdir($d);
    if ($created) mysqli_query($admin, "DROP DATABASE `$db`");
    $left = mysqli_query($admin, "SHOW DATABASES LIKE '$db'");
    echo ($left && mysqli_num_rows($left) === 0 ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n");
    echo (count(files_under($store)) === count($filesBefore) ? "No files left in private_storage/admin_tickets\n" : "WARNING files left in private_storage/admin_tickets\n");
    echo "\n$pass passed, $fail failed\n";
    exit($fail ? 1 : 0);
}
