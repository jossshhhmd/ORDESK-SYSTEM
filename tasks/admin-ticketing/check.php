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
/** V2.1015: every ticket now needs receivers and every item a description; older scenarios add the defaults here. New-rule tests call adt_save directly. */
function chk_save($conn, array $a, $id, array $in, $files, $send) {
    if (!isset($in['receivers'])) $in['receivers'] = [strtoupper((string)$a['department']) === 'ADMIN OFFICE' ? 'MIS' : 'ADMIN OFFICE'];
    foreach ((array)($in['items'] ?? []) as $k => $it) if (is_array($it) && !isset($it['description'])) $in['items'][$k]['description'] = 'Check item description';
    return adt_save($conn, $a, $id, $in, $files, $send);
}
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
    $fields = ['ticket_type' => $type, 'receivers[0]' => 'ADMIN OFFICE']; $files = [];
    foreach ($rows as $i => $r) {
        $fields["items[$i][name]"] = $r[0]; $fields["items[$i][amount]"] = $r[1]; $fields["items[$i][description]"] = 'Check item description';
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
        mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_1013_admin_tickets.sql') . "
" . file_get_contents($root . '/migrations/V2_1015_admin_ticket_departments.sql') . "\n" . file_get_contents($root . '/migrations/V2_1016_admin_ticket_marks.sql') . "\n" . file_get_contents($root . '/migrations/V2_1076_admin_ticket_delivery.sql'));
        $err = '';
        do { if (mysqli_errno($conn)) $err = mysqli_error($conn); } while (mysqli_more_results($conn) && mysqli_next_result($conn));
        if (mysqli_errno($conn)) $err = mysqli_error($conn);
        return $err;
    };
    $e1 = $import(); $e2 = $import();
    $v1084 = mysqli_query($conn, file_get_contents($root . '/migrations/V2_1084_courier_booking.sql'));
    t('0 V2.1084 columns import on top', $v1084 === true, mysqli_error($conn));
    t('0 V2.1085 booker columns import on top', mysqli_query($conn, file_get_contents($root . '/migrations/V2_1085_courier_booker.sql')) === true, mysqli_error($conn));
    mysqli_query($conn, 'CREATE TABLE branch_master (branch_code VARCHAR(30), business_group VARCHAR(20), area_ho VARCHAR(20))');
    mysqli_query($conn, "INSERT INTO branch_master VALUES ('ASIA','SW','MM1'),('CENT','SW','MM1'),('CENT','SW','MM2'),('GALE','SW','MM2'),('STAR','SW','H.O'),('STAR','SW','NORTH'),('ACCOUNTING','SW','H.O.'),('AYLA','SW',''),('OGAL','OCAMPOS','MM2'),('OBIC','OCAMPOS','')");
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
    [$f, $files] = item_form([['Purchase Supplies', '100'], ['Purchase Supplies', '250.50'], ['Purchase Supplies', '49.50']], 'APPROVAL', $PDF);
    $r = cgi_save($cgi, $db, $a1, 0, true, $f, $files);
    t('1 Branch A sends 3-item Approval with pictures + receipts', !empty($r['ok']), json_encode($r));
    $T1 = (int)($r['id'] ?? 0); $row = $get($T1);
    t('1 ticket ADT-0001, PENDING_ADL, owner ADL X, 3 items, 6 files', $row && $row['ticket_no'] === 'ADT-0001' && $row['status'] === 'PENDING_ADL' && (int)$row['adl_user_id'] === 10 && count($row['items']) === 3 && (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_ticket_files WHERE ticket_id=?', 'i', $T1)[0]['c'] === 6, json_encode($row));
    t('1 total = sum of items (400.00)', $row && $row['total_amount'] === '400.00', (string)($row['total_amount'] ?? ''));
    [$f, $files] = item_form([['Purchase Supplies', '75']], 'APPROVAL', $PDF);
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
    t('1 other branch cannot resend it', rejected(fn() => chk_save($conn, actor($b1), $T1, ['items' => $itemsOf($T1)], null, true)) === ADT_STALE);
    chk_save($conn, actor($a2), $T1, ['items' => $itemsOf($T1)], null, true); // same-branch colleague resends, existing files kept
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
    chk_save($conn, actor($a1), $T1, ['items' => $edit], null, true);
    $row = $get($T1);
    t('1 resend after Admin revision goes straight to PENDING_ADMIN (no ADL)', $row['status'] === 'PENDING_ADMIN' && (int)$row['adl_user_id'] === 10 && $bellAdl($adlX, $T1) === 0, $row['status']);
    t('1 total = sum after edit (449.50)', $row['total_amount'] === '449.50' && abs(array_sum(array_column($row['items'], 'amount')) - 449.5) < 0.001, (string)$row['total_amount']);
    adt_decide($conn, actor($adminOff), $T1, 'ADMIN_APPROVE', '', '');
    $row = $get($T1);
    t('1 Admin approve -> APPROVED with admin name', $row['status'] === 'APPROVED' && (int)$row['admin_by'] === 12 && $row['admin_name'] === 'User 12');
    t('1 double Admin Approve is stale and changes once', rejected(fn() => adt_decide($conn, actor($adminOff), $T1, 'ADMIN_APPROVE', '', '')) === ADT_STALE && $logN($T1, 'ADMIN_APPROVE') === 1);
    [$f, $files] = item_form([['Purchase Supplies', '500']], 'APPROVAL', $PDF);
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
    [$f, $files] = item_form([['Purchase Supplies', '1200']], 'APPROVAL', $PDF);
    $r = cgi_save($cgi, $db, $ho, 0, true, $f, $files);
    $H1 = (int)($r['id'] ?? 0); $row = $get($H1);
    t('2 H.O approval goes straight to PENDING_ADMIN (no ADL)', !empty($r['ok']) && $row['status'] === 'PENDING_ADMIN' && $row['requester_type'] === 'HO' && $row['adl_user_id'] === null, json_encode($r));
    t('2 ADL X cannot decide the H.O ticket', rejected(fn() => adt_decide($conn, actor($adlX), $H1, 'ADL_APPROVE', '', '')) !== null);
    adt_decide($conn, actor($adminOff), $H1, 'ADMIN_APPROVE', '', '');
    t('2 Admin approves the H.O approval', $status($H1) === 'APPROVED');
    $bk = ['ticket_type' => 'BOOKING', 'contact_person' => 'Juan Cruz', 'contact_number' => '0917 123 4567', 'drop_pin_url' => 'https://maps.example.com/p/1'];
    $cr = ['courier' => 'Transportify', 'vehicle' => 'H100', 'req_date' => '2026-12-18', 'origin_kind' => 'BRANCH', 'origin_group' => 'SW', 'origin_branch' => 'ASIA', 'trip' => 'ONE', 'booker_name' => 'Ana Reyes', 'booker_number' => '0918 765 4321'];
    $B1 = chk_save($conn, actor($ho), 0, $bk, null, true);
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
    $B2 = chk_save($conn, actor($ho), 0, $bk, null, true);
    adt_decide($conn, actor($adminOff), $B2, 'ADMIN_REJECT', 'Not allowed today', '');
    t('2 Reject with remarks -> REJECTED, final has no actions', $status($B2) === 'REJECTED' && !$fin($B2, $ho) && !$fin($B2, $adminOff));
    t('2 Branch booking needs a pickup location, then goes straight to Admin', rejected(fn() => chk_save($conn, actor($a1), 0, $bk, null, true)) === 'Enter the pickup location (up to 255 characters).'
        && $status(chk_save($conn, actor($a1), 0, $bk + $cr + ['pickup_location' => 'Branch counter'], null, true)) === 'PENDING_ADMIN');
    t('2 bad contact number refused; empty pin refused; plain-text pin accepted', rejected(fn() => chk_save($conn, actor($ho), 0, ['contact_number' => 'abc'] + $bk, null, true)) !== null && rejected(fn() => chk_save($conn, actor($ho), 0, ['drop_pin_url' => ''] + $bk, null, true)) !== null && chk_save($conn, actor($ho), 0, ['drop_pin_url' => 'H.O'] + $bk, null, false) > 0);

    echo "== Scenario 3: Permissions ==\n";
    $PA = $get($T1); $fileA = (int)ap_rows($conn, 'SELECT id FROM admin_ticket_files WHERE ticket_id=? LIMIT 1', 'i', $T1)[0]['id'];
    $canFile = fn(array $u) => adt_can_view(adt_get($GLOBALS['conn'], (int)adt_file($GLOBALS['conn'], $fileA)['ticket_id']), actor($u));
    t('3 Branch A (same branch) can open ticket A, its file, and the form', adt_can_view($get($T1), actor($a2)) && $canFile($a2) && adt_can_form($get($T1), actor($a2)));
    t('3 Branch B blocked from ticket A view, file, form, edit and list', !adt_can_view($get($T1), actor($b1)) && !$canFile($b1) && !adt_can_form($get($T1), actor($b1)) && !adt_can_edit($get($T1), actor($b1)) && !in_array($T1, array_map('intval', array_column(adt_list($conn, actor($b1), 'mine'), 'id')), true));
    t('3 ADL Y adl list excludes ticket A', !in_array($T1, array_map('intval', array_column(adt_list($conn, actor($adlY), 'adl'), 'id')), true));
    $D = chk_save($conn, actor($a1), 0, ['ticket_type' => 'APPROVAL', 'items' => [['name' => 'For Purchase', 'amount' => '10']]], null, false);
    $dr = $get($D);
    t('3 draft saved without a ticket number, status DRAFT', $dr['status'] === 'DRAFT' && $dr['ticket_no'] === null);
    t('3 draft visible to its creator only', adt_can_view($dr, actor($a1)) && !adt_can_view($dr, actor($a2)) && !adt_can_view($dr, actor($adminOff)) && !adt_can_view($dr, actor($sysAdmin)) && !adt_can_view($dr, actor($adlX)));
    t('3 draft not in a colleague or admin list', !in_array($D, array_map('intval', array_column(adt_list($conn, actor($a2), 'mine'), 'id')), true) && !in_array($D, array_map('intval', array_column(adt_list($conn, actor($adminOff), 'queue'), 'id')), true) && in_array($D, array_map('intval', array_column(adt_list($conn, actor($a1), 'mine'), 'id')), true));
    t('3 colleague cannot edit or delete the draft', rejected(fn() => adt_delete_draft($conn, actor($a2), $D)) === ADT_STALE && rejected(fn() => chk_save($conn, actor($a2), $D, ['items' => []], null, false)) === ADT_STALE);
    adt_delete_draft($conn, actor($a1), $D);
    t('3 creator deletes the draft (rows gone)', $get($D) === null && (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_ticket_items WHERE ticket_id=?', 'i', $D)[0]['c'] === 0);
    // System Admin + acting mode
    $pa = chk_save($conn, actor($ho), 0, $bk, null, true); // PENDING_ADMIN booking
    $pl = $T2; // PENDING_ADL owned by ADL Y after the reassign
    t('3 System Admin cannot create or decide', !adt_can_create(actor($sysAdmin)) && rejected(fn() => chk_save($conn, actor($sysAdmin), 0, $bk, null, true)) === 'Your account cannot create admin tickets.'
        && rejected(fn() => adt_decide($conn, actor($sysAdmin), $pa, 'BOOKED', '', 'TRK-999')) === 'You cannot take this action on this ticket.'
        && rejected(fn() => adt_decide($conn, actor($sysAdmin), $pl, 'ADL_APPROVE', '', '')) === 'You cannot take this action on this ticket.');
    t('3 System Admin can view tickets and the queue (read only)', adt_can_view($get($T1), actor($sysAdmin)) && adt_can_queue(actor($sysAdmin)));
    t('3 acting as ADL decides as that ADL (V2.1013 John 2026-12-07)', adt_can_adl($get($pl), actor($adlY, $acting())) && adt_decide($conn, actor($adlY, $acting()), $pl, 'ADL_APPROVE', '', '') !== false && $status($pl) === 'PENDING_ADMIN');
    t('3 acting as Admin Office books as that user', adt_can_admin($get($pa), actor($adminOff, $acting())) && adt_decide($conn, actor($adminOff, $acting()), $pa, 'BOOKED', '', 'TRK-999') !== false && $status($pa) === 'BOOKED');
    $pc = chk_save($conn, actor($ho, $acting()), 0, $bk, null, true);
    t('3 acting as a requester creates, sends and cancels', adt_can_create(actor($ho, $acting())) && $status($pc) === 'PENDING_ADMIN' && adt_cancel($conn, actor($ho, $acting()), $pc) !== false && $status($pc) === 'CANCELLED');
    // assignments
    foreach ([['ADL X', $adlX, []], ['Admin Office', $adminOff, []], ['H.O', $ho, []], ['acting System Admin', $sysAdmin, $acting()]] as [$nm, $u, $x]) {
        t("3 $nm cannot save assignments", rejected(fn() => adt_save_assignments($conn, actor($u, $x), 10, ['MM1-C'])) === 'Only the System Admin can change ADL branch assignments.');
    }
    t('3 assignments unchanged after refused saves', adt_adl_for_branch($conn, 'MM1-C') === null && adt_adl_for_branch($conn, 'MM1-A') === 11);
    t('3 System Admin: unknown branch and non-ADL user refused', rejected(fn() => adt_save_assignments($conn, actor($sysAdmin), 10, ['NOPE'])) === 'Choose valid branches only.' && rejected(fn() => adt_save_assignments($conn, actor($sysAdmin), 14, ['MM1-C'])) === 'Choose a valid ADL user.');
    // no ADL
    $nC = (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_tickets')[0]['c'];
    t('3 branch with no ADL refused, nothing saved', rejected(fn() => chk_save($conn, actor($c1), 0, ['ticket_type' => 'APPROVAL', 'items' => [['name' => 'For Purchase', 'amount' => '20']]], null, true)) === 'Your branch has no ADL assigned yet. Ask System Admin.' && (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_tickets')[0]['c'] === $nC);
    // uploads
    $nRows = fn() => (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_tickets')[0]['c'];
    $nFiles = fn() => count(files_under($store));
    $before = $nRows(); $fb = $nFiles();
    $many = []; for ($i = 0; $i < 11; $i++) $many[] = ["Booking", '5'];
    [$f, $files] = item_form($many, 'APPROVAL', $PDF);
    $r = cgi_save($cgi, $db, $a1, 0, true, $f, array_slice($files, 0, 6));
    t('3 11th item refused, no row, no file', empty($r['ok']) && ($r['kind'] ?? '') === 'user' && ($r['msg'] ?? '') === 'Add at most 10 entries.' && $nRows() === $before && $nFiles() === $fb, json_encode($r));
    foreach ([['PNG', 'x.png', $PNG], ['DOCX', 'x.docx', zip_bytes('word/document.xml')]] as [$nm, $fn, $bytes]) {
        [$f, $files] = item_form([['Purchase Supplies', '10'], ['Purchase Supplies', '20']], 'APPROVAL', $PDF);
        $files[2] = ['items[1][photo]', $fn, $bytes]; // item 0 files are valid and saved first, then item 1 fails: they must be cleaned up
        $r = cgi_save($cgi, $db, $a1, 0, true, $f, $files);
        t("3 $nm picture refused with a user-safe message, no row, no leftover file", empty($r['ok']) && ($r['kind'] ?? '') === 'user' && $nRows() === $before && $nFiles() === $fb, json_encode($r));
    }
    [$f, $files] = item_form([['Purchase Supplies', '10']], 'APPROVAL', $PDF);
    $files[1] = ['items[0][receipt]', 'x.docx', zip_bytes('word/document.xml')];
    $r = cgi_save($cgi, $db, $a1, 0, true, $f, $files);
    t('3 DOCX receipt refused, nothing left behind', empty($r['ok']) && ($r['kind'] ?? '') === 'user' && $nRows() === $before && $nFiles() === $fb, json_encode($r));
    [$f, $files] = item_form([['Purchase Supplies', '10']], 'APPROVAL', $PDF);
    $r = cgi_save($cgi, $db, $a1, 0, true, $f, array_slice($files, 0, 0));
    t('3 Send with no file at all refused, nothing left behind', empty($r['ok']) && ($r['kind'] ?? '') === 'user' && $nRows() === $before && $nFiles() === $fb, json_encode($r));
    t('3 Send with only an item picture (no receipt) is accepted', !empty($r0 = cgi_save($cgi, $db, $a1, 0, true, $f, array_slice($files, 0, 1))['ok']));
    // V2.1016 multiple files per item: items[0][photo][] x3 + items[0][receipt][] x2
    [$f, $files] = item_form([['Purchase Supplies', '40']], 'APPROVAL', $PDF);
    $multi = [['items[0][photo][]', 'a1.pdf', $PDF], ['items[0][photo][]', 'a2.pdf', $PDF], ['items[0][photo][]', 'a3.pdf', $PDF], ['items[0][receipt][]', 'r1.pdf', $PDF], ['items[0][receipt][]', 'r2.pdf', $PDF]];
    $r = cgi_save($cgi, $db, $a1, 0, false, $f, $multi); // a draft, so the remove test below can edit it
    $MT = (int)($r['id'] ?? 0); $mt = $MT ? $get($MT) : null;
    t('3 five files on one item: 3 pictures + 2 receipts, all saved', !empty($r['ok']) && $mt && count($mt['items'][0]['files']['ITEM_PHOTO'] ?? []) === 3 && count($mt['items'][0]['files']['RECEIPT'] ?? []) === 2, json_encode($r));
    $kinds = array_column(ap_rows($conn, 'SELECT kind FROM admin_ticket_files WHERE ticket_id=? ORDER BY id', 'i', $MT), 'kind');
    t('3 stored kinds stay unique per item (ITEM_PHOTO, ITEM_PHOTO2, ITEM_PHOTO3, RECEIPT, RECEIPT2)', $kinds === ['ITEM_PHOTO', 'ITEM_PHOTO2', 'ITEM_PHOTO3', 'RECEIPT', 'RECEIPT2'], json_encode($kinds));
    $tooMany = []; for ($i = 0; $i < 11; $i++) $tooMany[] = ['items[0][photo][]', "p$i.pdf", $PDF];
    $before2 = $nRows(); $fb2 = $nFiles();
    $r = cgi_save($cgi, $db, $a1, 0, true, $f, $tooMany);
    t('3 11 files on one item refused, nothing left behind', empty($r['ok']) && ($r['kind'] ?? '') === 'user' && $nRows() === $before2 && $nFiles() === $fb2, json_encode($r));
    // remove one saved file on resend-style save; the rest stay, the freed kind is reused
    $gone = (int)$mt['items'][0]['files']['ITEM_PHOTO'][1]['id']; $gonePath = $mt['items'][0]['files']['ITEM_PHOTO'][1]['path'];
    $rid = (int)$mt['items'][0]['id'];
    adt_save($conn, actor($a1), $MT, ['items' => [['id' => $rid, 'name' => 'For Purchase', 'amount' => '40', 'description' => 'Note', 'remove' => [$gone]]]], null, false);
    $mt = $get($MT);
    t('3 removing one saved file deletes only that file (row + disk)', count($mt['items'][0]['files']['ITEM_PHOTO'] ?? []) === 2 && count($mt['items'][0]['files']['RECEIPT'] ?? []) === 2 && !is_file(__DIR__ . '/../../' . $gonePath));
    $r = cgi_save($cgi, $db, $a1, $MT, false, $f + ['items[0][id]' => $rid], [['items[0][photo][]', 'new.pdf', $PDF]]);
    t('3 a new file after a removal takes the freed kind (still unique)', !empty($r['ok']) && count(array_unique(array_column(ap_rows($conn, 'SELECT kind FROM admin_ticket_files WHERE item_id=?', 'i', $rid), 'kind'))) === 5, json_encode($r));
    $m = rejected(fn() => chk_save($conn, actor($a1), 0, ['ticket_type' => 'APPROVAL', 'items' => [['name' => 'Cabinet', 'amount' => '5']]], null, true));
    t('3 entry category outside the list refused', $m === 'Choose a category for each entry: Booking, Purchase Supplies, For Purchase, Permit.', (string)$m);
    $cl = fn(array $it, $strict = true) => adt_clean_input('APPROVAL', ['items' => [$it]], actor($a1), $strict);
    foreach (ADT_DROPS as $d) { $r = $cl(['name' => $d, 'amount' => '', 'description' => 'Note']); t("3 Drop '$d' accepted, blank amount saved as 0", $r['items'][0]['name'] === $d && $r['items'][0]['amount'] === '0' && $r['total'] === '0.00', json_encode($r['items'])); }
    t('3 amount given still validated (abc refused)', rejected(fn() => $cl(['name' => 'Permit', 'amount' => 'abc', 'description' => 'Note'])) === 'Enter an amount greater than 0 (up to 2 decimals).');
    t('3 amount 0 typed is refused (blank is the way to skip)', rejected(fn() => $cl(['name' => 'Permit', 'amount' => '0', 'description' => 'Note'])) === 'Enter an amount greater than 0 (up to 2 decimals).');
    t('3 mixed amounts: 100 + blank totals 100.00', adt_clean_input('APPROVAL', ['items' => [['name' => 'Booking', 'amount' => '100', 'description' => 'A1'], ['name' => 'Permit', 'amount' => '', 'description' => 'B1']]], actor($a1), true)['total'] === '100.00');
    t('3 free-text name refused; blank Drop allowed in a draft only', rejected(fn() => $cl(['name' => 'Router', 'amount' => '5', 'description' => 'Note'])) !== null && rejected(fn() => $cl(['name' => '', 'amount' => '5', 'description' => 'Note'])) !== null && $cl(['name' => '', 'amount' => '5', 'description' => 'Note'], false)['items'][0]['name'] === '');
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
    $own = chk_save($conn, actor($adminOff), 0, $bk + ['courier' => 'Lalamove', 'vehicle' => 'Sedan (200 kg)'] + $cr, null, true);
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
    echo "== Scenario 4: V2.1015 departments + item description ==
";
    $okIn = fn(array $over = []) => $over + ['ticket_type' => 'APPROVAL', 'requesting_dept' => 'MIS', 'receivers' => ['ADMIN OFFICE', 'ACCOUNTING'], 'items' => [['name' => 'For Purchase', 'amount' => '100', 'description' => 'For the new office']]];
    t('4 no involved department is fine: Admin Section is always added, and a posted Admin Section is not duplicated', adt_save($conn, actor($ho), 0, $okIn(['receivers' => []]), null, false) > 0 && (function() use ($conn, $get, $ho, $okIn) { $i = adt_save($conn, actor($ho), 0, $okIn(['receivers' => ['ADMIN OFFICE', 'ADMIN OFFICE']]), null, false); return $get($i)['receivers'] === ['ADMIN OFFICE']; })());
    t('4 receiver equal to requesting refused', rejected(fn() => adt_save($conn, actor($ho), 0, $okIn(['receivers' => ['MIS']]), null, true)) === 'The receiving department must be different from the requesting department.');
    t('4 unknown receiving or requesting department refused', rejected(fn() => adt_save($conn, actor($ho), 0, $okIn(['receivers' => ['NOPE']]), null, true)) === 'Choose a valid receiving department / section.' && rejected(fn() => adt_save($conn, actor($ho), 0, $okIn(['requesting_dept' => 'NOPE']), null, true)) === 'Choose a valid requesting department / section.');
    t('4 item without description refused', rejected(fn() => adt_save($conn, actor($ho), 0, ['items' => [['name' => 'For Purchase', 'amount' => '100', 'description' => '']]] + $okIn(), null, true)) === 'Enter a description for each entry (2 to 500 characters).');
    $q = adt_save($conn, actor($ho), 0, $okIn(), null, false);
    $qr = $get($q);
    t('4 draft keeps requesting, receivers (in order) and the item description', $qr['requesting'] === 'MIS' && $qr['receivers'] === ['ADMIN OFFICE', 'ACCOUNTING'] && $qr['items'][0]['description'] === 'For the new office');
    adt_save($conn, actor($ho), $q, $okIn(['requesting_dept' => '', 'receivers' => ['HR'], 'items' => [['id' => (int)$qr['items'][0]['id'], 'name' => 'For Purchase', 'amount' => '100', 'description' => 'Changed note']]]), null, false);
    $qr = $get($q);
    t('4 re-save replaces receivers, blank requesting falls back to my department, description updates, no duplicates', $qr['receivers'] === ['ADMIN OFFICE', 'HR'] && $qr['requesting'] === strtoupper($ho['dept']) && $qr['items'][0]['description'] === 'Changed note'
        && (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM admin_ticket_departments WHERE ticket_id=$q AND kind='REQ'"))[0] === 1);
    $bq = adt_save($conn, actor($ho), 0, ['ticket_type' => 'BOOKING', 'requesting_dept' => 'MIS', 'receivers' => ['ADMIN OFFICE'], 'contact_person' => 'Juan Cruz', 'contact_number' => '0917 123 4567', 'drop_pin_url' => 'H.O'], null, false);
    t('4 Delivery ticket stores them too', $get($bq)['receivers'] === ['ADMIN OFFICE'] && $get($bq)['requesting'] === 'MIS');
    adt_delete_draft($conn, actor($ho), $q);
    $left = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT (SELECT COUNT(*) FROM admin_ticket_departments WHERE ticket_id=$q) + (SELECT COUNT(*) FROM admin_ticket_item_notes n WHERE n.item_id NOT IN (SELECT id FROM admin_ticket_items))"))[0];
    t('4 deleting a draft leaves no department or item-note rows behind', $left === 0);
    echo "== Scenario 5: V2.1016 involved departments mark before APPROVED ==\n";
    $acc = $mk(50, 'STAFF', 'ACCOUNTING'); $acc2 = $mk(52, 'STAFF', 'ACCOUNTING'); $hr = $mk(51, 'STAFF', 'HR'); $outsider = $mk(53, 'STAFF', 'STOCK MANAGEMENT');
    $mkTicket = function (array $recv) use ($cgi, $db, $PDF, $ho) {
        [$f, $files] = item_form([['Purchase Supplies', '100']], 'APPROVAL', $PDF);
        unset($f['receivers[0]']); foreach ($recv as $i => $d) $f["receivers[$i]"] = $d; $f['requesting_dept'] = 'MIS';
        $r = cgi_save($cgi, $db, $ho, 0, true, $f, $files);
        return $r['ok'] ? (int)$r['id'] : 0;
    };
    $st = fn($id) => $get($id)['status'];
    $I1 = $mkTicket(['ADMIN OFFICE', 'ACCOUNTING', 'HR']);
    t('5 ticket with involved departments goes to Admin first', $I1 > 0 && $st($I1) === 'PENDING_ADMIN' && adt_involved_depts($get($I1)) === ['ACCOUNTING', 'HR']);
    t('5 involved departments cannot see it or act before Admin approves', !adt_can_view($get($I1), actor($acc)) && !adt_can_involved($get($I1), actor($acc)));
    t('5 Admin approve -> Approved by Admin (PENDING_INVOLVED), not Approved; form opens right away for the requester (V2.1033), not for outsiders', adt_decide($conn, actor($adminOff), $I1, 'ADMIN_APPROVE', '', '') === 'PENDING_INVOLVED' && $st($I1) === 'PENDING_INVOLVED' && adt_can_form($get($I1), actor($ho)) && !adt_can_form($get($I1), actor($outsider)));
    t('5 each involved department can now see it; outsider and branch user cannot', adt_can_view($get($I1), actor($acc)) && adt_can_view($get($I1), actor($hr)) && !adt_can_view($get($I1), actor($outsider)) && !adt_can_view($get($I1), actor($a1)));
    t('5 To Approve count 1 for Accounting; list shows it; requester can still cancel', adt_counts($conn, actor($acc))['involved'] === 1 && in_array($I1, array_map('intval', array_column(adt_list($conn, actor($acc), 'involved'), 'id')), true) && adt_can_cancel($get($I1), actor($ho)));
    t('5 Accounting approves -> still waiting for HR', adt_decide($conn, actor($acc), $I1, 'INVOLVED_APPROVE', '', '') === 'PENDING_INVOLVED' && $st($I1) === 'PENDING_INVOLVED');
    t('5 a colleague in the same department cannot approve twice; requester and outsider cannot approve', rejected(fn() => adt_decide($conn, actor($acc2), $I1, 'INVOLVED_APPROVE', '', '')) === 'You cannot take this action on this ticket.' && rejected(fn() => adt_decide($conn, actor($outsider), $I1, 'INVOLVED_APPROVE', '', '')) === 'You cannot take this action on this ticket.' && rejected(fn() => adt_decide($conn, actor($ho), $I1, 'INVOLVED_APPROVE', '', '')) === 'You cannot take this action on this ticket.');
    t('5 HR approves -> APPROVED; the form opens for the requester and every involved department', adt_decide($conn, actor($hr), $I1, 'INVOLVED_APPROVE', '', '') === 'APPROVED' && $st($I1) === 'APPROVED' && adt_can_form($get($I1), actor($ho)) && adt_can_form($get($I1), actor($acc)) && adt_can_form($get($I1), actor($hr)) && !adt_can_form($get($I1), actor($outsider)));
    $I2 = $mkTicket(['ADMIN OFFICE', 'ACCOUNTING', 'HR']);
    adt_decide($conn, actor($adminOff), $I2, 'ADMIN_APPROVE', '', '');
    adt_decide($conn, actor($hr), $I2, 'INVOLVED_APPROVE', '', '');
    t('5 revision needs remarks', rejected(fn() => adt_decide($conn, actor($acc), $I2, 'INVOLVED_REVISION', '', '')) === 'Add remarks so the requester knows why (3 to 2000 characters).');
    t('5 Accounting asks for revision -> For Revision, HR approval kept', adt_decide($conn, actor($acc), $I2, 'INVOLVED_REVISION', 'Please attach the quotation.', '') === 'FOR_REVISION' && $get($I2)['revision_by'] === 'INV' && $get($I2)['marks']['HR']['state'] === 'MARKED' && $get($I2)['marks']['ACCOUNTING']['state'] === 'REVISION');
    $keepItems = array_map(fn($i) => ['id' => (int)$i['id'], 'name' => $i['item_name'], 'amount' => $i['amount'], 'description' => $i['description']], $get($I2)['items']);
    adt_save($conn, actor($ho), $I2, ['requesting_dept' => 'MIS', 'receivers' => ['ADMIN OFFICE', 'ACCOUNTING', 'HR'], 'items' => $keepItems], null, true);
    t('5 resend goes back to the department that asked only (not Admin, not HR); its old mark is cleared', $st($I2) === 'PENDING_INVOLVED' && !isset($get($I2)['marks']['ACCOUNTING']) && $get($I2)['marks']['HR']['state'] === 'MARKED' && adt_can_involved($get($I2), actor($acc)) && !adt_can_involved($get($I2), actor($hr)));
    t('5 Accounting approves after the revision -> APPROVED', adt_decide($conn, actor($acc), $I2, 'INVOLVED_APPROVE', '', '') === 'APPROVED');
    $I3 = $mkTicket(['ADMIN OFFICE']);
    t('5 Admin Section only: Admin approve -> APPROVED straight away (no involved)', adt_decide($conn, actor($adminOff), $I3, 'ADMIN_APPROVE', '', '') === 'APPROVED');
    $I4 = $mkTicket(['ADMIN OFFICE', 'ACCOUNTING']);
    adt_decide($conn, actor($adminOff), $I4, 'ADMIN_APPROVE', '', '');
    t('5 bell: Accounting gets one ticket-waiting item; HR and outsider get none', count(array_filter($bell($acc), fn($i) => intval($i['record_id']) === $I4 && $i['kind'] === 'ADT_INV')) === 1 && count(array_filter($bell($hr), fn($i) => intval($i['record_id']) === $I4)) === 0 && count(array_filter($bell($outsider), fn($i) => intval($i['record_id']) === $I4)) === 0);
    t('5 Delivery tickets have no involved step', adt_involved_depts($get($bq)) === []);
    /* ---------- 9 V2.1076 courier booking + delivery monitoring ---------- */
    $pm = $mk(40, 'STAFF', 'PMMD'); $pm2 = $mk(41, 'STAFF', 'PMMD'); $im = $mk(42, 'STAFF', 'INVENTORY MANAGEMENT'); $hr = $mk(43, 'STAFF', 'HR');
    $base = ['ticket_type' => 'BOOKING', 'contact_person' => 'Juan Cruz', 'contact_number' => '0917 123 4567', 'drop_pin_url' => 'H.O'];
    $n = fn($id) => (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_ticket_delivery WHERE ticket_id=?', 'i', $id)[0]['c'];
    $ver = fn($id) => adt_dlv_ver($get($id)['delivery'] ?? ['delivery_status' => '']);
    $upd = fn(array $u, $id, array $in) => rejected(fn() => adt_update_delivery($conn, actor($u), $id, $in + ['ver' => $ver($id)]));
    $lastLog = fn($id) => (string)(ap_rows($conn, 'SELECT details FROM admin_ticket_logs WHERE ticket_id=? ORDER BY id DESC LIMIT 1', 'i', $id)[0]['details'] ?? '');
    $allLog = fn() => (int)ap_rows($conn, 'SELECT COUNT(*) c FROM admin_ticket_logs')[0]['c'];
    t('9 courier required on send for PMMD', rejected(fn() => chk_save($conn, actor($pm), 0, $base, null, true)) === 'Choose the courier: Transportify or Lalamove.');
    t('9 Booking Date required on send', rejected(fn() => chk_save($conn, actor($pm), 0, ['req_date' => ''] + $cr + $base, null, true)) === 'Enter the Booking Date.');
    $d1 = chk_save($conn, actor($pm), 0, $cr + $base, null, true); $r = $get($d1)['delivery'];
    t('9 courier row saved: branch origin, Booking Date without time', $r['company'] === 'ASIA' && $r['origin_kind'] === 'BRANCH' && $r['trip'] === 'ONE' && $r['via_branches'] === null && $r['courier'] === 'Transportify' && $r['requested_at'] === '2026-12-18 00:00:00' && $r['delivery_status'] === 'Waiting For Pickup');
    t('9 Inventory Management is a courier department', adt_courier_on($conn, null, actor($im)));
    $h1 = chk_save($conn, actor($hr), 0, $cr + $base, null, true);
    t('9 courier fields posted by another department are ignored', $n($h1) === 0 && $get($h1)['delivery'] === null && adt_courier_on($conn, null, actor($a1)) && !adt_courier_on($conn, null, actor($hr)));
    t('9 no monitoring before Booked', $upd($pm, $d1, ['delivery_status' => 'In Transit']) !== null);
    adt_decide($conn, actor($adminOff), $d1, 'BOOKED', '', '21187421');
    adt_decide($conn, actor($adminOff), $h1, 'BOOKED', '', '555');
    $stamp = $get($d1)['updated_at'];
    t('9 booker + drop-off contacts both saved; booker required on send', $get($d1)['delivery']['booker_name'] === 'Ana Reyes' && $get($d1)['delivery']['booker_number'] === '0918 765 4321' && $get($d1)['contact_person'] === 'Juan Cruz'
        && rejected(fn() => chk_save($conn, actor($pm), 0, ['booker_name' => ''] + $cr + $base, null, true)) === 'Enter the booker name (2 to 100 characters).'
        && rejected(fn() => chk_save($conn, actor($pm), 0, ['booker_number' => 'abc'] + $cr + $base, null, true)) === 'Enter a valid booker number (7 to 20 digits, + or -).');
    $ok = ['delivery_status' => '', 'price' => '1,850.00'];
    t('9 admin-booked: the requester cannot update it', !adt_can_monitor($get($d1), actor($pm)) && $upd($pm, $d1, $ok) !== null);
    t('9 unrelated department and System Admin refused', $upd($hr, $d1, $ok) !== null && $upd($sysAdmin, $d1, $ok) !== null);
    t('9 booking without a courier row has no monitoring', !adt_can_monitor($get($h1), actor($hr)));
    mysqli_query($conn, "UPDATE admin_ticket_delivery SET stop_date='2026-12-18', stops=1, distance_km=12, payment='Credit' WHERE ticket_id=$d1");
    t('9 admin-booked: the Admin section updates', $upd($adminOff, $d1, $ok) === null); $r = $get($d1)['delivery'];
    t('9 price saved, status kept, removed fields not wiped', $r['delivery_status'] === 'Waiting For Pickup' && $r['price'] === '1850.00' && $r['stop_date'] === '2026-12-18' && (int)$r['stops'] === 1 && (float)$r['distance_km'] === 12.0 && $r['payment'] === 'Credit' && $r['completed_at'] === null && $logN($d1, 'DELIVERY_UPDATE') === 1);
    $nl = $allLog(); $at = $get($d1)['delivery']['updated_at'];
    t('9 same values saved again write nothing (no log, no update)', $upd($adminOff, $d1, ['price' => '1850']) === null && $allLog() === $nl && $get($d1)['delivery']['updated_at'] === $at);
    t('9 form without a version is refused', rejected(fn() => adt_update_delivery($conn, actor($adminOff), $d1, ['price' => '1'])) === ADT_STALE);
    $seen = $ver($d1); $upd($adminOff, $d1, ['price' => '1900']);
    t('9 stale form (second admin) refused, twice, nothing overwritten', rejected(fn() => adt_update_delivery($conn, actor($adminOff), $d1, ['price' => '5', 'ver' => $seen])) === ADT_STALE && rejected(fn() => adt_update_delivery($conn, actor($adminOff), $d1, ['price' => '5', 'ver' => $seen])) === ADT_STALE && $get($d1)['delivery']['price'] === '1900.00');
    $upd($adminOff, $d1, $ok);
    t('9 ticket updated_at untouched (no repeat bell)', $get($d1)['updated_at'] === $stamp);
    $q = array_values(array_filter(adt_list($conn, actor($adminOff), 'queue'), fn($x) => (int)$x['id'] === $d1));
    t('9 queue row carries courier + delivery status, shown as Pending', $q && $q[0]['dlv_courier'] === 'Transportify' && adt_dlv_label($q[0]['dlv_status']) === 'Pending' && adt_dlv_label('In Transit') === 'Pending');
    t('9 removed statuses and bad price refused', $upd($adminOff, $d1, ['delivery_status' => 'In Transit']) !== null && $upd($adminOff, $d1, ['delivery_status' => 'Waiting For Pickup']) !== null && $upd($adminOff, $d1, ['price' => 'abc']) !== null);
    t('9 Completed saved, time stamped automatically', $upd($adminOff, $d1, ['delivery_status' => 'Completed'] + $ok) === null && ($doneAt = $get($d1)['delivery']['completed_at']) !== null && abs(strtotime($doneAt) - time()) < 180);
    t('9 Completed logged with Pending as the old status', strpos($lastLog($d1), "Status: Pending \u{2192} Completed") === 0, $lastLog($d1));
    t('9 after Completed a change without a reason is refused', strpos((string)$upd($adminOff, $d1, ['price' => '2,000']), 'Enter the reason for this edit') === 0 && $get($d1)['delivery']['price'] === '1850.00');
    t('9 no change after Completed needs no reason and writes nothing', ($nl = $allLog()) && $upd($adminOff, $d1, $ok) === null && $allLog() === $nl);
    t('9 SOA edit saved: status and Completed time stay', $upd($adminOff, $d1, ['delivery_status' => 'Cancelled', 'price' => '2000', 'edit_reason' => "SOA\nStatus: forged"]) === null && $get($d1)['delivery']['delivery_status'] === 'Completed' && $get($d1)['delivery']['completed_at'] === $doneAt && $get($d1)['delivery']['price'] === '2000.00');
    t('9 edit after Completed logged exactly, typed newlines cannot add a line', $lastLog($d1) === "Price: \u{20B1}1,850.00 \u{2192} \u{20B1}2,000.00\nReason: SOA Status: forged" && $logN($d1, 'DELIVERY_EDIT_DONE') === 1, $lastLog($d1));
    $rm = fn($u, $id, array $in) => rejected(fn() => adt_save_remarks($conn, actor($u), $id, $in + ['ver' => adt_remarks_ver($get($id)['delivery'])]));
    t('9 remarks: requester refused; reason required once Completed', $rm($pm, $d1, ['admin_remarks' => 'x']) !== null && $rm($adminOff, $d1, ['admin_remarks' => 'SOA checked']) !== null);
    t('9 remarks saved with old -> new and reason', $rm($adminOff, $d1, ['admin_remarks' => 'SOA checked', 'edit_reason' => 'SOA received']) === null && $get($d1)['delivery']['admin_remarks'] === 'SOA checked' && $lastLog($d1) === "Remarks: (blank) \u{2192} SOA checked\nReason: SOA received", $lastLog($d1));
    t('9 stale remarks form refused, same text writes nothing', rejected(fn() => adt_save_remarks($conn, actor($adminOff), $d1, ['admin_remarks' => 'other', 'ver' => sha1(''), 'edit_reason' => 'abc'])) === ADT_STALE && ($nl = $allLog()) && $rm($adminOff, $d1, ['admin_remarks' => 'SOA checked']) === null && $allLog() === $nl);
    t('9 History rows carry the actor name', in_array('User 12', array_column(adt_logs($conn, $d1), 'actor_name'), true));
    $d2 = chk_save($conn, actor($pm), 0, ['ticket_type' => 'BOOKING', 'vehicle' => 'Van'], null, false);
    t('9 partial draft keeps what was typed', $n($d2) === 1 && $get($d2)['delivery']['vehicle'] === 'Van' && $get($d2)['delivery']['courier'] === null && $get($d2)['delivery']['origin_kind'] === null);
    adt_delete_draft($conn, actor($pm), $d2);
    t('9 deleting the draft removes its courier row', $n($d2) === 0);
    $d3 = chk_save($conn, actor($pm), 0, $cr + $base, null, true);
    adt_decide($conn, actor($adminOff), $d3, 'ADMIN_REVISION', 'Change the vehicle', '');
    chk_save($conn, actor($pm), $d3, ['vehicle' => 'SEDAN'] + $cr + $base, null, true);
    t('9 revise and resend updates the courier row', $n($d3) === 1 && $get($d3)['delivery']['vehicle'] === 'SEDAN');
    /* Self-Book + tracking correction */
    $adm2 = $mk(44, 'STAFF', 'ADMIN OFFICE'); $adm3 = $mk(45, 'STAFF', 'ADMIN OFFICE');
    $sf = ['booked_by' => 'SELF', 'tracking_no' => '21187421'] + $cr + $base;
    t('10 self-book without a tracking number refused', rejected(fn() => chk_save($conn, actor($pm), 0, ['tracking_no' => ''] + $sf, null, true)) === 'Enter the tracking number (3 to 60 characters).');
    $s1 = chk_save($conn, actor($pm), 0, $sf, null, true); $x = $get($s1);
    t('10 self-book goes straight to Booked, no admin name', $x['status'] === 'BOOKED' && $x['tracking_no'] === '21187421' && $x['admin_by'] === null && $x['delivery']['booked_by'] === 'SELF' && $logN($s1, 'SELF_BOOKED') === 1);
    $h2 = chk_save($conn, actor($hr), 0, $sf, null, true);
    t('10 forged self-book from another department goes to Admin', $status($h2) === 'PENDING_ADMIN' && $get($h2)['tracking_no'] === null);
    $s2 = chk_save($conn, actor($pm), 0, $sf, null, false);
    t('10 self draft keeps its tracking number', $get($s2)['tracking_no'] === '21187421' && $status($s2) === 'DRAFT');
    chk_save($conn, actor($pm), $s2, ['booked_by' => 'ADMIN'] + $sf, null, true);
    t('10 switching back to Admin Section clears the tracking number', $get($s2)['tracking_no'] === null && $status($s2) === 'PENDING_ADMIN');
    t('10 self-booked: the booker updates, the Admin section cannot before Completed, outsiders refused', adt_can_monitor($get($s1), actor($pm)) && $upd($pm2, $s1, $ok) === null && !adt_can_monitor($get($s1), actor($adminOff)) && $upd($adminOff, $s1, $ok) !== null && $upd($hr, $s1, $ok) !== null && adt_can_request_fix($get($s1), actor($pm)) && !adt_can_request_fix($get($s1), actor($adminOff)));
    t('10 booker cannot write Admin remarks', !adt_can_track($get($s1), actor($pm)) && rejected(fn() => adt_save_remarks($conn, actor($pm), $s1, ['admin_remarks' => 'x', 'ver' => adt_remarks_ver($get($s1)['delivery'])])) !== null);
    t('10 For Review counts the self-booking until remarks are saved', ($k0 = adt_kpi_counts($conn, actor($adminOff), 'queue')['review']) > 0 && $rm($adminOff, $s1, ['admin_remarks' => 'Checked']) === null && adt_kpi_counts($conn, actor($adminOff), 'queue')['review'] === $k0 - 1);
    t('10 clearing the remarks puts the self-booking back in For Review', $rm($adminOff, $s1, ['admin_remarks' => '']) === null && adt_kpi_counts($conn, actor($adminOff), 'queue')['review'] === $k0);
    $fix = ['tracking_no' => '21187427', 'reason' => 'Wrong last digit'] + $cr;
    $ask = fn($u, $id, $in) => rejected(fn() => adt_request_fix($conn, actor($u), $id, $in));
    $ans = fn($u, $id, $dec, $rem = '', $at = null) => rejected(fn() => adt_decide_fix($conn, actor($u), $id, $dec, $rem, $at ?? $get($id)['delivery']['fix_at']));
    t('10 Admin section cannot ask; unchanged values and missing reason refused', $ask($adminOff, $s1, $fix) !== null && $ask($pm, $s1, ['tracking_no' => '21187421'] + $fix) !== null && $ask($pm, $s1, ['reason' => ''] + $fix) !== null);
    t('10 no correction on an admin-booked delivery', $ask($pm, $d3, $fix) !== null);
    t('10 request saved, values unchanged', $ask($pm, $s1, $fix) === null && $get($s1)['tracking_no'] === '21187421' && adt_fix_data($get($s1))['new'] === ['tracking_no' => '21187427']);
    t('10 second open request refused', $ask($pm, $s1, ['vehicle' => 'SEDAN'] + $fix) !== null);
    t('10 open request counts in the queue', adt_counts($conn, actor($adminOff))['queue'] === count(adt_list($conn, actor($adminOff), 'queue', ['status' => 'PENDING_ADMIN'])) + 1);
    t('10 requester cannot answer; stale request refused', $ans($pm, $s1, 'CONFIRM') !== null && $ans($adminOff, $s1, 'CONFIRM', '', '2000-01-01 00:00:00') !== null);
    t('10 decline needs remarks', $ans($adminOff, $s1, 'DECLINE') !== null);
    t('10 decline changes nothing', $ans($adminOff, $s1, 'DECLINE', 'App shows 21187421') === null && $get($s1)['tracking_no'] === '21187421' && !$get($s1)['delivery']['fix_at']);
    $stamp = $get($s1)['updated_at']; $ask($pm, $s1, $fix);
    t('10 confirm applies only the requested field, ticket updated_at untouched', $ans($adminOff, $s1, 'CONFIRM') === null && $get($s1)['tracking_no'] === '21187427' && $get($s1)['delivery']['vehicle'] === 'H100' && $get($s1)['updated_at'] === $stamp && $logN($s1, 'CORRECTION_CONFIRM') === 1);
    $o1 = chk_save($conn, actor($adm2), 0, $sf, null, true); $ask($adm2, $o1, $fix);
    t('10 nobody confirms their own request', $ans($adm2, $o1, 'CONFIRM') !== null && $ans($adm3, $o1, 'CONFIRM') === null);
    $ask($pm, $s1, ['vehicle' => 'SEDAN'] + $fix);
    $upd($pm, $s1, ['delivery_status' => 'Completed'] + $ok);
    t('10 after Completed the booker is locked, the Admin section edits with a reason', $get($s1)['delivery']['delivery_status'] === 'Completed' && !adt_can_monitor($get($s1), actor($pm)) && $upd($pm, $s1, ['price' => '1', 'edit_reason' => 'no right']) !== null && $upd($adminOff, $s1, ['price' => '2100', 'edit_reason' => 'SOA']) === null);
    t('10 open request still answerable after Completed, no new one', $ans($adminOff, $s1, 'CONFIRM') === null && $get($s1)['delivery']['vehicle'] === 'SEDAN' && $ask($pm, $s1, $fix) !== null);

    $kinds = fn($u, $id) => array_values(array_map(fn($i) => $i['kind'], array_filter($bell($u), fn($i) => (int)$i['record_id'] === $id)));
    $s3 = chk_save($conn, actor($pm), 0, $sf, null, true); $ask($pm, $s3, $fix);
    t('10 bell: Admin gets the correction and the monitoring notice', in_array('ADT_FIX', $kinds($adm3, $s3), true) && in_array('ADT_SELF', $kinds($adm3, $s3), true) && !in_array('ADT_FIX', $kinds($adm3, $s1), true), implode(',', $kinds($adm3, $s3)));
    t('10 bell: no "Ticket booked" news for a self-booking, still sent for an admin booking', $kinds($pm, $s3) === [] && in_array('ADT_UPDATE', $kinds($pm, $d1), true), implode(',', $kinds($pm, $s3)) . '|' . implode(',', $kinds($pm, $d1)));

    /* ---------- 11 requesting list = the account's own sections ---------- */
    $mp = $mk(46, 'STAFF', 'MANPOWER PLANNING'); $exe = $mk(47, 'STAFF', 'EXECUTIVE');
    $mine = fn(array $u) => array_merge(...array_values(adt_requesting_groups(actor($u))));
    t('11 Inventory Management gets exactly its 5 sections', $mine($im) === ['INVENTORY MANAGEMENT', 'STOCK MANAGEMENT', 'SW STOCK MANAGEMENT', 'PRODUCTION', 'PRODUCTION SW'], implode(',', $mine($im)));
    t('11 Manpower Planning, PMMD and Retail each get their own group only', $mine($mp) === ['MANPOWER PLANNING', 'MIS', 'AUDIT', 'ADMIN OFFICE'] && $mine($pm) === ['HR', 'PMMD'] && $mine($a1) === ['RETAIL', 'ADL'], implode(',', $mine($mp)) . '|' . implode(',', $mine($pm)) . '|' . implode(',', $mine($a1)));
    t('11 an account with no known group still gets every group', count($mine($exe)) > 10);
    $send = fn(array $u, $req, array $recv = []) => chk_save($conn, actor($u), 0, ['requesting_dept' => $req, 'receivers' => $recv] + $base, null, false);
    t('11 blank requesting saves as own department', $get($send($im, ''))['requesting'] === 'INVENTORY MANAGEMENT' && $get($send($mp, ''))['requesting'] === 'MANPOWER PLANNING');
    $i5 = chk_save($conn, actor($im), 0, ['requesting_dept' => 'PRODUCTION SW', 'receivers' => ['ACCOUNTING']] + $cr + $base, null, true);
    t('11 own section accepted on send, outside receiver still allowed, courier kept', $get($i5)['requesting'] === 'PRODUCTION SW' && $get($i5)['receivers'] === ['ADMIN OFFICE', 'ACCOUNTING'] && $n($i5) === 1);
    t('11 another group is refused on send', rejected(fn() => chk_save($conn, actor($im), 0, ['requesting_dept' => 'MIS'] + $cr + $base, null, true)) === 'Choose a valid requesting department / section.');
    t('11 labels as LGT/LOG', adt_req_title('STOCK MANAGEMENT') === 'Ocampos Stock Management' && adt_req_title('INVENTORY MANAGEMENT') === 'Inventory Manager' && adt_req_title('HR') === 'HR');

    /* ---------- 12 V2.1084 branches, sections, trips, KPI ---------- */
    $b = adt_branches($conn);
    t('12 branches: H.O-only left out, STAR kept, no-area branches kept, groups right', !isset($b['ACCOUNTING']) && ($b['STAR']['areas'] ?? null) === ['NORTH'] && ($b['AYLA']['areas'] ?? null) === [] && ($b['OBIC']['group'] ?? '') === 'OCAMPOS' && $b['CENT']['areas'] === ['MM1', 'MM2']);
    $send = fn(array $u, array $in) => rejected(fn() => chk_save($conn, actor($u), 0, $in + $base + ['pickup_location' => 'Counter'], null, true));
    t('12 unknown branch, wrong group and H.O entry refused', $send($pm, ['origin_branch' => 'NOPE'] + $cr) === 'Choose a valid branch.' && $send($pm, ['origin_group' => 'OCAMPOS'] + $cr) === 'Choose a valid branch.' && $send($pm, ['origin_branch' => 'ACCOUNTING'] + $cr) === 'Choose a valid branch.');
    t('12 section outside my department refused; own section saved One Way', $send($pm, ['origin_kind' => 'SECTION', 'origin_section' => 'MIS'] + $cr) === 'Choose a section under your department.'
        && ($sx = chk_save($conn, actor($pm), 0, ['origin_kind' => 'SECTION', 'origin_section' => 'PMMD'] + $cr + $base, null, true)) && $get($sx)['delivery']['company'] === 'PMMD' && $get($sx)['delivery']['origin_kind'] === 'SECTION');
    t('12 Two Way: branch only, needs a stop, unknown stop refused', $send($pm, ['origin_kind' => 'SECTION', 'origin_section' => 'PMMD', 'trip' => 'TWO', 'via' => ['CENT']] + $cr) === 'Two Way is for branch bookings only.'
        && $send($pm, ['trip' => 'TWO'] + $cr) === 'Pick at least one pasabay branch for a Two Way trip.' && $send($pm, ['trip' => 'TWO', 'via' => ['NOPE']] + $cr) === 'Choose valid pasabay branches.');
    $w = chk_save($conn, actor($pm), 0, ['trip' => 'TWO', 'via' => ['CENT', 'ASIA', 'CENT'], 'via_add' => 'AYLA'] + $cr + $base, null, true); $wd = $get($w)['delivery'];
    t('12 Two Way saved without duplicates or the pickup itself; route starts at H.O and ends at the branch', $wd['via_branches'] === 'CENT,AYLA' && adt_route_text($wd['origin_kind'], $wd['company'], $wd['trip'], $wd['via_branches'], 'H.O') === "H.O \u{2192} CENT \u{2192} AYLA \u{2192} ASIA");
    t('12 open-booking flag lists the pickup branch only', in_array('ASIA', adt_open_branches($conn), true) && !in_array('CENT', adt_open_branches($conn), true));
    $bw = chk_save($conn, actor($a1), 0, ['origin_kind' => 'SECTION', 'origin_section' => 'PMMD', 'origin_branch' => 'CENT'] + $cr + $base + ['pickup_location' => 'Counter'], null, true); $bd = $get($bw)['delivery'];
    t('12 branch account: own branch forced, posted branch / section ignored', $bd['origin_kind'] === 'BRANCH' && $bd['company'] === 'MM1-A');
    $bs = chk_save($conn, actor($a1), 0, ['booked_by' => 'SELF', 'tracking_no' => 'BR-100'] + $cr + $base + ['pickup_location' => 'Counter'], null, true);
    t('12 branch self-book goes straight to Booked and can ask a correction', $status($bs) === 'BOOKED' && adt_can_request_fix($get($bs), actor($a2)) && !adt_can_request_fix($get($bs), actor($b1)));
    t('12 booking date unchanged + same values = nothing to correct', rejected(fn() => adt_request_fix($conn, actor($a1), $bs, ['tracking_no' => 'BR-100', 'reason' => 'abc'] + $cr)) === 'Change at least one value before you send the request.');
    t('12 correction to Two Way logs old -> new, confirm applies it', $ask($a1, $bs, ['tracking_no' => 'BR-100', 'reason' => 'pasabay', 'trip' => 'TWO', 'via' => ['CENT']] + $cr) === null && strpos($lastLog($bs), "Trip: One Way \u{2192} Two Way") !== false
        && $ans($adminOff, $bs, 'CONFIRM') === null && $get($bs)['delivery']['via_branches'] === 'CENT' && strpos($lastLog($bs), "Pasabay branches: (none) \u{2192} CENT") !== false, $lastLog($bs));
    t('12 correction back to One Way clears the stops', $ask($a1, $bs, ['tracking_no' => 'BR-100', 'reason' => 'no pasabay'] + $cr) === null && $ans($adminOff, $bs, 'CONFIRM') === null && $get($bs)['delivery']['via_branches'] === null && $get($bs)['delivery']['trip'] === 'ONE');
    /* legacy row: booked before V2.1084 */
    $lg = chk_save($conn, actor($pm), 0, $sf, null, true);
    mysqli_query($conn, "UPDATE admin_ticket_delivery SET origin_kind=NULL, company='2LOG', requested_at='2026-12-18 21:00:00' WHERE ticket_id=$lg");
    t('12 legacy row: tracking-only correction keeps the old company', $ask($pm, $lg, ['tracking_no' => '999999', 'reason' => 'typo', 'courier' => 'Transportify', 'vehicle' => 'H100', 'req_date' => '2026-12-18']) === null && array_keys(adt_fix_data($get($lg))['new']) === ['tracking_no']
        && $ans($adminOff, $lg, 'CONFIRM') === null && $get($lg)['delivery']['company'] === '2LOG' && $get($lg)['delivery']['requested_at'] === '2026-12-18 21:00:00');
    mysqli_query($conn, "UPDATE admin_ticket_delivery SET fix_data='{\"name\":\"x\",\"new\":{\"company\":\"ABC\",\"requested_at\":\"2026-12-19 08:00:00\"}}', fix_reason='old', fix_by=40, fix_at=NOW() WHERE ticket_id=$lg");
    t('12 a request made before V2.1084 can still be confirmed', $ans($adminOff, $lg, 'CONFIRM') === null && $get($lg)['delivery']['company'] === 'ABC');
    $fr = chk_save($conn, actor($pm), 0, $sf, null, true); $k1 = adt_kpi_counts($conn, actor($adminOff), 'queue')['review'];
    t('12 For Review leaves out a Completed self-booking that has no remarks', $upd($pm, $fr, ['delivery_status' => 'Completed'] + $ok) === null && adt_kpi_counts($conn, actor($adminOff), 'queue')['review'] === $k1 - 1 && !in_array($fr, array_map('intval', array_column(adt_list($conn, actor($adminOff), 'queue', ['kpi' => 'review']), 'id')), true));
    /* V2.1086 vehicle list per courier */
    $veh = fn(array $in) => rejected(fn() => chk_save($conn, actor($pm), 0, $in + $cr + $base, null, true));
    t('12 vehicle must be on the chosen courier list', $veh(['vehicle' => 'Motorcycle (20 kg)']) === 'Choose a Transportify vehicle from the list.' && $veh(['vehicle' => 'Long / H100']) !== null && $veh(['courier' => 'Lalamove', 'vehicle' => 'Motorcycle (20 kg)']) === null);
    $ov = chk_save($conn, actor($pm), 0, $sf, null, true);
    mysqli_query($conn, "UPDATE admin_ticket_delivery SET vehicle='Long / H100' WHERE ticket_id=$ov");
    $same = ['tracking_no' => '777001', 'reason' => 'typo', 'vehicle' => 'Long / H100'] + $cr;
    t('12 typed vehicle: kept on a tracking-only correction, refused once the courier changes', $ask($pm, $ov, ['courier' => 'Lalamove'] + $same) === 'Choose a Lalamove vehicle from the list.' && $ask($pm, $ov, $same) === null && array_keys(adt_fix_data($get($ov))['new']) === ['tracking_no']);
    $rv = chk_save($conn, actor($pm), 0, $cr + $base, null, true);
    mysqli_query($conn, "UPDATE admin_ticket_delivery SET vehicle='Long / H100' WHERE ticket_id=$rv");
    adt_decide($conn, actor($adminOff), $rv, 'ADMIN_REVISION', 'Check the address', '');
    t('12 typed vehicle: kept on resend', rejected(fn() => chk_save($conn, actor($pm), $rv, ['vehicle' => 'Long / H100'] + $cr + $base, null, true)) === null && $get($rv)['delivery']['vehicle'] === 'Long / H100');
    /* Price is required to Complete (John 2026-12-23) */
    $pa = chk_save($conn, actor($pm), 0, $cr + $base, null, true); adt_decide($conn, actor($adminOff), $pa, 'BOOKED', '', 'PRICE-1');
    $ps = chk_save($conn, actor($pm), 0, $sf, null, true);
    $need = 'Enter the price. A Completed delivery needs one.';
    t('12 no Completed without a price, booker and Admin section', $upd($adminOff, $pa, ['delivery_status' => 'Completed', 'price' => '']) === $need && $upd($pm, $ps, ['delivery_status' => 'Completed', 'price' => '']) === $need
        && $get($pa)['delivery']['delivery_status'] === 'Waiting For Pickup' && $get($ps)['delivery']['completed_at'] === null);
    t('12 Cancelled needs no price; Completed with one saves; the price cannot be cleared afterwards', $upd($pm, $ps, ['delivery_status' => 'Cancelled', 'price' => '']) === null && $upd($adminOff, $pa, ['delivery_status' => 'Completed', 'price' => '100']) === null
        && $upd($adminOff, $pa, ['price' => '', 'edit_reason' => 'clear it']) === $need && $get($pa)['delivery']['price'] === '100.00');
    $act = fn() => actor($adminOff, $acting());
    t('12 admin acting mode edits as the Admin section and the log names the System Admin', adt_save_remarks($conn, $act(), $bs, ['admin_remarks' => 'Acting', 'ver' => adt_remarks_ver($get($bs)['delivery'])]) === true && strpos($lastLog($bs), 'by System Admin') !== false);
    $kp = adt_kpi_counts($conn, actor($adminOff), 'queue'); $match = true;
    foreach (ADT_KPIS as $k => $def) $match = $match && $kp[$k] === count(adt_list($conn, actor($adminOff), 'queue', ['kpi' => $k]));
    t('12 every KPI card number equals the rows it opens', $match && $kp['completed'] > 0 && $kp['review'] > 0, json_encode($kp));
    $mineK = adt_kpi_counts($conn, actor($a1), 'mine');
    t('12 My Tickets KPI is scoped to the account', array_sum($mineK) > 0 && array_sum($mineK) < array_sum($kp) && array_sum(adt_kpi_counts($conn, actor($b1), 'mine')) === 0, json_encode($mineK));

    /* 20 per page */
    for ($i = 0; $i < 25; $i++) chk_save($conn, actor($pm), 0, $cr + $base, null, true);
    $all = array_column(adt_list($conn, actor($adminOff), 'queue'), 'id');
    $p1 = adt_list($conn, actor($adminOff), 'queue', ['page' => 1], $pg1); $p2 = adt_list($conn, actor($adminOff), 'queue', ['page' => 2], $pg2);
    t('12 page 1 and 2 are 20 rows each, in order, no overlap', count($p1) === 20 && array_merge(array_column($p1, 'id'), array_column($p2, 'id')) === array_slice($all, 0, 40) && $pg1['total'] === count($all) && $pg2['page'] === 2 && $pg1['pages'] === (int)ceil(count($all) / 20), json_encode($pg1));
    $last = adt_list($conn, actor($adminOff), 'queue', ['page' => 999], $pg9); adt_list($conn, actor($adminOff), 'queue', ['page' => 'x'], $pg0);
    t('12 a page out of range is clamped', $pg9['page'] === $pg9['pages'] && count($last) === count($all) - 20 * ($pg9['pages'] - 1) && $pg0['page'] === 1);
    adt_list($conn, actor($adminOff), 'queue', ['page' => 1, 'type' => 'BOOKING'], $pgB);
    t('12 filters and KPI page over their own total; a courier-only list counts no approvals', $pgB['approvals'] === 0 && $pgB['total'] < $pg1['total'] && $pg1['approvals'] === $pg1['total'] - $pgB['total'] && count(adt_list($conn, actor($b1), 'mine', ['page' => 1], $pgN)) === $pgN['total']);

    /* before the V2.1085 import, then before the V2.1084 import */
    mysqli_query($conn, 'ALTER TABLE admin_ticket_delivery DROP COLUMN booker_name, DROP COLUMN booker_number');
    t('12 V2.1084 without V2.1085: courier form stays off', !adt_courier_ready($conn));
    mysqli_query($conn, 'ALTER TABLE admin_ticket_delivery DROP COLUMN trip, DROP COLUMN origin_kind, DROP COLUMN via_branches, DROP COLUMN admin_remarks, DROP COLUMN remarks_by, DROP COLUMN remarks_at');
    t('12 before the import: new courier form and KPI off, monitoring and lists still work', !adt_courier_ready($conn) && !adt_courier_on($conn, null, actor($pm)) && adt_kpi_counts($conn, actor($adminOff), 'queue') === [] && count(adt_list($conn, actor($adminOff), 'queue', ['kpi' => 'completed'])) > 1
        && !adt_can_request_fix($get($bs), actor($a1)) && $upd($a1, $bs, $ok) === null && ($old = chk_save($conn, actor($pm), 0, $base, null, true)) && $status($old) === 'PENDING_ADMIN');

    mysqli_query($conn, 'DROP TABLE admin_ticket_delivery');
    $d4 =chk_save($conn, actor($pm), 0, $base, null, true);
    t('9 without the new table the old delivery flow still works', !adt_delivery_ready($conn) && $status($d4) === 'PENDING_ADMIN' && $get($d4)['delivery'] === null && count(adt_list($conn, actor($pm), 'mine')) > 0 && !adt_courier_on($conn, null, actor($pm)));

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
