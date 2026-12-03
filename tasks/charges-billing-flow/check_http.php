<?php
/* Charges billing flow - HTTP end-to-end check (CLI only). Starts a private php -S server against a fixture DB cloned (schema only)
   from monitoring_system, then drives the REAL page: section submits, Audit submits, legacy direct-post blocked, Billing approves,
   AR download per section (own = 200, other = 404), bell notifications. Fixture DB, server, session files and AR files are removed. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8125;
$db = 'ordesk_chk_http_' . bin2hex(random_bytes(4));
$arDir = $root . '/private_storage/charge_billing';
$arBefore = glob($arDir . '/*/*/*.docx') ?: [];
$fail = 0; $pass = 0;
function ok($c, $l) { global $fail, $pass; if ($c) $pass++; else { $fail++; echo "FAIL: $l\n"; } }
$proc = null;
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    foreach ([[2, 'Audit Staff', 'STAFF', 'AUDIT', ''], [3, 'Billing Staff', 'STAFF', 'BILLING', ''], [7, 'Acct Staff', 'STAFF', 'ACCOUNTING', ''],
              [9, 'Cash Staff', 'STAFF', 'CASH MANAGEMENT', ''], [8, 'Omoa Branch', 'RETAIL', 'RETAIL', 'OMOA'], [10, 'Other Branch', 'RETAIL', 'RETAIL', 'OGAL'], [11, 'Billing Custom', 'STAFF', 'BILLING', '']] as $u) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ({$u[0]},'{$u[1]}','u{$u[0]}@test.local','{$u[2]}','{$u[3]}','{$u[4]}','ACTIVE')");
    }
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . __DIR__ . '/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);

    $U = [
        'audit' => ['user_id' => 2, 'email' => 'u2@test.local', 'full_name' => 'Audit Staff', 'role' => 'STAFF', 'department' => 'AUDIT', 'branch' => ''],
        'billing' => ['user_id' => 3, 'email' => 'u3@test.local', 'full_name' => 'Billing Staff', 'role' => 'STAFF', 'department' => 'BILLING', 'branch' => ''],
        'acct' => ['user_id' => 7, 'email' => 'u7@test.local', 'full_name' => 'Acct Staff', 'role' => 'STAFF', 'department' => 'ACCOUNTING', 'branch' => ''],
        'cash' => ['user_id' => 9, 'email' => 'u9@test.local', 'full_name' => 'Cash Staff', 'role' => 'STAFF', 'department' => 'CASH MANAGEMENT', 'branch' => ''],
        'bcust' => ['user_id' => 11, 'email' => 'u11@test.local', 'full_name' => 'Billing Custom', 'role' => 'STAFF', 'department' => 'BILLING', 'branch' => ''],
        'omoa' => ['user_id' => 8, 'email' => 'u8@test.local', 'full_name' => 'Omoa Branch', 'role' => 'RETAIL', 'department' => 'RETAIL', 'branch' => 'OMOA'],
        'ogal' => ['user_id' => 10, 'email' => 'u10@test.local', 'full_name' => 'Other Branch', 'role' => 'RETAIL', 'department' => 'RETAIL', 'branch' => 'OGAL'],
    ];
    $req = function ($who, $path, $post = null) use (&$U, $port) {
        $h = "X-Test-User: " . json_encode($U[$who]) . "\r\n";
        $o = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => $h, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($post !== null) { $o['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $o['http']['content'] = http_build_query($post + ['csrf_token' => 'testcsrf']); }
        $body = @file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        return [$code, (string)$body, implode("\n", $hd)];
    };
    $row = function ($where) use ($conn) { return mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM audit_charge_monitoring WHERE category<>'EMPLOYEE' AND $where ORDER BY id DESC LIMIT 1")); };
    $mirror = function ($id) use ($conn) { return mysqli_fetch_assoc(mysqli_query($conn, "SELECT c.billing_status,c.status,c.submitter_section FROM audit_charge_monitoring c JOIN audit_charge_details_links l ON l.employee_charge_id=c.id WHERE l.financial_charge_id=" . intval($id))); };
    $entry = function ($branch, $name, $amt) { return ['action' => 'save_record', 'charges_details' => 1, 'location' => 'RETAIL', 'area_ho' => 'OFJI', 'category' => 'LOST_PRODUCT', 'branch_section' => $branch, 'employee_name' => $name, 'transaction_date' => date('Y-m-d'), 'item_count' => 1, 'items' => [['code' => 'RING-1', 'particular' => 'Ring', 'quantity' => 1, 'unit_price' => $amt]]]; };

    /* A: submissions enter Billing with the right submitter info */
    $req('acct', 'charges_monitoring.php?view=entry&type=LOST_PRODUCT'); // warms schema ensure
    [$c1] = $req('acct', 'charges_monitoring.php?view=entry&type=LOST_PRODUCT', $entry('OMOA', 'Juan Acct', 250));
    $rA = $row("employee_name='Juan Acct'");    ok($rA && $rA['billing_status'] === 'SUBMITTED' && $rA['status'] === 'DRAFT' && $rA['submitter_section'] === 'ACCOUNTING' && $rA['submitter_department'] === 'FINANCE' && (int)$rA['created_by'] === 7, "A1 section staff submit -> SUBMITTED, dept FINANCE / section ACCOUNTING (HTTP $c1, row " . json_encode($rA ? [$rA['billing_status'], $rA['submitter_department'], $rA['submitter_section']] : null) . ')');
    [$c2] = $req('audit', 'charges_monitoring.php?view=entry&type=LOST_PRODUCT', $entry('OMOA', 'Maria Audit', 400) + ['save_mode' => 'POSTED']);
    $rB = $row("employee_name='Maria Audit'");
    ok($rB && $rB['billing_status'] === 'SUBMITTED' && $rB['status'] === 'DRAFT' && $rB['submitter_section'] === 'AUDIT' && !$rB['posted_at'], "A2 Audit submit (even with save_mode=POSTED) -> SUBMITTED Draft, not posted (HTTP $c2)");
    [$c3] = $req('omoa', 'charges_monitoring.php?view=entry&type=LOST_PRODUCT', $entry('OMOA', 'Pedro Branch', 500));
    $rC = $row("employee_name='Pedro Branch'");
    ok($rC && $rC['billing_status'] === 'SUBMITTED' && $rC['submitter_branch'] === 'OMOA', "A3 branch submit -> SUBMITTED, branch OMOA (HTTP $c3)");
    $req('omoa', 'charges_monitoring.php?view=entry&type=LOST_PRODUCT', $entry('OGAL', 'Wrong Branch', 100));
    ok($row("employee_name='Wrong Branch'") === null, 'A4 branch account cannot submit for another branch');
    [, $qb] = $req('billing', 'charges_monitoring.php?view=billing&type=ALL');
    ok($rA && $rB && $rC && strpos($qb, $rA['record_no']) !== false && strpos($qb, $rB['record_no']) !== false && strpos($qb, $rC['record_no']) !== false, 'A5 Billing queue lists all 3 submissions (section, Audit, branch)');
    $req('audit', 'charges_monitoring.php', ['action' => 'post_record', 'record_id' => $rB['id']]);
    ok($row("id=" . (int)$rB['id'])['status'] === 'DRAFT', 'A6 Audit post_record cannot bypass Billing');
    $m = $mirror($rA['id']); ok($m && $m['billing_status'] === 'PENDING_LINK' && $m['submitter_section'] === 'ACCOUNTING', 'A7 linked Employee Charge is held as "For Receiving" (PENDING_LINK: no Billing queue/bell entry of its own)');

    /* C1: bell before approval - Billing + Audit see SUBMITTED */
    [, $bb] = $req('billing', 'live_notifications.php'); [, $ba] = $req('audit', 'live_notifications.php');
    ok(strpos($bb, 'CHARGE_SUBMITTED') !== false && strpos($bb, $rA['record_no']) !== false, 'C1 Billing bell shows submitted charges');
    ok(strpos($ba, 'CHARGE_SUBMITTED') !== false, 'C2 Audit bell shows submitted charges');

    /* C5: Billing user under Custom Access with AUDIT=NONE keeps the charge bell (item module CHARGES -> CHARGES_SUBMIT, always on) */
    $req('bcust', 'live_notifications.php'); // warms access schema
    $cu = mysqli_query($conn, "INSERT INTO ordesk_user_module_permissions (user_id,module_key,access_level,granted_by) VALUES (11,'AUDIT','NONE',1)");
    [, $bc] = $req('bcust', 'live_notifications.php?modules=CHARGES');
    $items = array_filter((array)(json_decode($bc, true)['snapshot']['items'] ?? []), function ($i) { return ($i['kind'] ?? '') === 'CHARGE_SUBMITTED'; });
    ok($cu && $items && !array_diff(array_column($items, 'module'), ['CHARGES']), 'C5 Billing with Custom Access AUDIT=NONE still gets the charge-submitted bell, item module CHARGES (items ' . count($items) . ')');

    /* Return + resubmit visibility, then approve all */
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_return', 'record_id' => $rA['id'], 'reason' => 'Wrong amount typed']);
    ok($row("id=" . (int)$rA['id'])['billing_status'] === 'RETURNED', 'B0 Billing return over HTTP -> RETURNED');
    [, $bs7] = $req('acct', 'live_notifications.php'); [, $bs9] = $req('cash', 'live_notifications.php');
    ok(strpos($bs7, 'CHARGE_RETURNED') !== false && strpos($bs7, $rA['record_no']) !== false && strpos($bs9, $rA['record_no']) === false, 'C3 returned charge bell reaches the submitting section only');
    $req('acct', 'charges_monitoring.php', ['action' => 'billing_resubmit', 'record_id' => $rA['id']]);
    ok($row("id=" . (int)$rA['id'])['billing_status'] === 'SUBMITTED', 'B0b section resubmit over HTTP');
    $in = ['pay_mode' => 'CASH', 'ref_no' => 'R-1', 'id_no' => 'E1', 'uom' => ['PC']];
    foreach ([$rA, $rB, $rC] as $r) $req('billing', 'charges_monitoring.php', ['action' => 'billing_receive', 'record_id' => $r['id']]);
    foreach ([$rA, $rB, $rC] as $r) $req('billing', 'charges_monitoring.php', ['action' => 'billing_approve', 'record_id' => $r['id']] + $in);
    $a = $row("id=" . (int)$rA['id']); $b = $row("id=" . (int)$rB['id']); $c = $row("id=" . (int)$rC['id']);
    ok($a['billing_status'] === 'APPROVED' && $b['billing_status'] === 'APPROVED' && $c['billing_status'] === 'APPROVED' && $a['status'] === 'POSTED' && $a['ar_no'] && $b['ar_no'] && $c['ar_no'] && $a['ar_no'] !== $b['ar_no'], 'B1 Billing approve over HTTP -> POSTED with distinct AR numbers');
    $m = $mirror($a['id']); ok($m && $m['billing_status'] === 'APPROVED' && $m['status'] === 'POSTED', 'B1b linked Employee Charge becomes Approved + Posted with the financial charge');

    /* R: Receive step (V2.1001) - Billing receives first, then returns or approves (AR optional) */
    $req('acct', 'charges_monitoring.php?view=entry&type=LOST_PRODUCT', $entry('OMOA', 'Rita Receive', 120));
    $req('acct', 'charges_monitoring.php?view=entry&type=LOST_PRODUCT', $entry('OMOA', 'Noel NoAR', 130));
    $rR = $row("employee_name='Rita Receive'"); $rN = $row("employee_name='Noel NoAR'");
    $drawer = function ($who, $r) use ($req) { return $req($who, 'charges_monitoring.php?view=billing&record=' . (int)$r['id'])[1]; };
    $d = $drawer('billing', $rR);
    ok($rR && $rN && strpos($d, 'Receive Charge') !== false && strpos($d, 'Approve + Generate AR') === false && strpos($d, 'Return to submitter') === false, 'R1 SUBMITTED drawer shows only Receive Charge (no Approve/Return yet)');
    $req('acct', 'charges_monitoring.php', ['action' => 'billing_receive', 'record_id' => $rR['id']]);
    $req('audit', 'charges_monitoring.php', ['action' => 'billing_receive', 'record_id' => $rR['id']]);
    $req('cash', 'charges_monitoring.php', ['action' => 'billing_receive', 'record_id' => $rR['id']]);
    ok($row("id=" . (int)$rR['id'])['billing_status'] === 'SUBMITTED', 'R2 submitter, Audit and other section cannot Receive');
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_approve', 'record_id' => $rR['id']] + $in);
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_approve_noar', 'record_id' => $rR['id']]);
    ok($row("id=" . (int)$rR['id'])['billing_status'] === 'SUBMITTED', 'R3 approve / approve-without-AR before Receive is refused');
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_receive', 'record_id' => $rR['id']]);
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_receive', 'record_id' => $rN['id']]);
    ok($row("id=" . (int)$rR['id'])['billing_status'] === 'RECEIVED' && $row("id=" . (int)$rN['id'])['billing_status'] === 'RECEIVED', 'R4 Billing Receive over HTTP -> RECEIVED');
    $d = $drawer('billing', $rR); [, $q] = $req('billing', 'charges_monitoring.php?view=billing&type=ALL');
    ok(strpos($d, 'Receive Charge') === false && strpos($d, 'Approve + Generate AR') !== false && strpos($d, 'Approve without AR') !== false && strpos($d, 'Return to submitter') !== false && strpos($q, $rR['record_no']) !== false, 'R5 RECEIVED drawer shows Approve + AR, Approve without AR, Return; record stays in the Billing queue');
    $d = $req('acct', 'charges_monitoring.php?view=records&record=' . (int)$rR['id'])[1] . $req('acct', 'charges_monitoring.php?view=my&record=' . (int)$rR['id'])[1];
    ok(strpos($d, 'Approve without AR') === false && strpos($d, 'Receive Charge') === false && strpos($d, 'Received') !== false, 'R6 submitter sees "Received" but no Billing buttons');
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_approve_noar', 'record_id' => $rN['id']]);
    $n = $row("id=" . (int)$rN['id']); $m = $mirror($n['id']);
    ok($n['billing_status'] === 'APPROVED' && $n['status'] === 'POSTED' && empty($n['ar_no']) && empty($n['ar_path']) && $m && $m['billing_status'] === 'APPROVED', 'R7 Approve without AR -> APPROVED + POSTED, no AR number/file, linked Employee Charge approved');
    $d = $drawer('billing', $rN);
    ok(strpos($d, 'Approve without AR') === false && strpos($d, 'Receive Charge') === false, 'R8 approved charge shows no Billing actions');
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_return', 'record_id' => $rR['id'], 'reason' => 'Amount does not match']);
    ok($row("id=" . (int)$rR['id'])['billing_status'] === 'RETURNED', 'R9 Return from RECEIVED -> RETURNED');
    $req('acct', 'charges_monitoring.php', ['action' => 'billing_resubmit', 'record_id' => $rR['id']]);
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_approve_noar', 'record_id' => $rR['id']]);
    ok($row("id=" . (int)$rR['id'])['billing_status'] === 'SUBMITTED', 'R10 after resubmit Billing must Receive again (approve refused)');
    $logs = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) n FROM audit_charge_monitoring_logs WHERE charge_id=" . (int)$rR['id'] . " AND action='BILLING_RECEIVE'"));
    ok(intval($logs['n'] ?? 0) === 1, 'R11 Receive is logged once');

    /* B: AR download scope */
    [$d1, $body1, $h1] = $req('acct', 'charges_monitoring.php?ar=' . $a['id']);
    ok($d1 === 200 && substr($body1, 0, 2) === 'PK' && stripos($h1, 'attachment') !== false, "B2 submitting section downloads its AR (HTTP $d1, docx, attachment)");
    ok($req('cash', 'charges_monitoring.php?ar=' . $a['id'])[0] === 404, 'B3 other section gets 404 on that AR');
    ok($req('audit', 'charges_monitoring.php?ar=' . $a['id'])[0] === 200 && $req('billing', 'charges_monitoring.php?ar=' . $a['id'])[0] === 200, 'B4 Audit + Billing can download any AR');
    ok($req('omoa', 'charges_monitoring.php?ar=' . $c['id'])[0] === 200 && $req('omoa', 'charges_monitoring.php?ar=' . $b['id'])[0] === 200, 'B5 branch downloads AR of its own branch (own + Audit-made)');
    ok($req('ogal', 'charges_monitoring.php?ar=' . $c['id'])[0] === 404 && $req('ogal', 'charges_monitoring.php?ar=' . $a['id'])[0] === 404, 'B6 a branch with no part in the charge gets 404 (OGAL vs OMOA charges)');

    /* C: bell after approval reaches the submitter */
    [, $ap7] = $req('acct', 'live_notifications.php');
    ok(strpos($ap7, 'CHARGE_APPROVED') !== false && strpos($ap7, 'AR ' . $a['ar_no']) !== false, 'C4 submitter bell shows Approved with the AR number');

    /* D: Bulk Entry submits to Billing (V2.987); EMPLOYEE bulk stays a legacy Draft */
    $tr = function ($html, $rn) { return preg_match('#<tr\b(?:(?!</tr>).)*' . preg_quote($rn, '#') . '(?:(?!</tr>).)*</tr>#s', $html, $m) ? $m[0] : ''; };
    $bb0 = ['transaction_date' => date('Y-m-d'), 'code' => 'RING-1', 'particular' => 'Ring', 'quantity' => 1, 'charge_amount' => 310, 'ho_department' => 'HR'];
    $req('audit', 'charges_monitoring.php?view=bulk&type=LOST_PRODUCT', ['action' => 'save_bulk_records', 'category' => 'LOST_PRODUCT', 'location' => 'HO', 'rows' => [$bb0 + ['control_no' => 'BK1'], $bb0 + ['control_no' => 'BK2', 'charge_amount' => 320]]]);
    $bk = []; $q = mysqli_query($conn, "SELECT * FROM audit_charge_monitoring WHERE category='LOST_PRODUCT' AND control_no IN ('BK1','BK2') ORDER BY control_no");
    while ($q && $r = mysqli_fetch_assoc($q)) $bk[] = $r;
    $allSub = count($bk) === 2; foreach ($bk as $r) $allSub = $allSub && $r['billing_status'] === 'SUBMITTED' && $r['status'] === 'DRAFT' && $r['submitter_section'] === 'AUDIT' && (int)$r['created_by'] === 2;
    ok($allSub, 'D1 Audit bulk H.O 2 rows -> SUBMITTED, Draft, section AUDIT, created_by 2 (rows ' . count($bk) . ')');
    $lg = 0; foreach ($bk as $r) { $x = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM audit_charge_monitoring_logs WHERE charge_id=" . (int)$r['id'] . " AND action='CREATE_SUBMITTED_BULK'")); $lg += (int)$x['c']; }
    ok($lg === 2, "D1b log CREATE_SUBMITTED_BULK written per row ($lg)");
    [, $qd] = $req('billing', 'charges_monitoring.php?view=billing&type=ALL');
    $okQ = count($bk) === 2; foreach ($bk as $r) { $t = $tr($qd, $r['record_no']); $okQ = $okQ && $t !== '' && strpos($t, 'For Receiving') !== false && strpos($t, 'Draft') === false; }
    ok($okQ, 'D2 Billing queue lists bulk rows with "For Receiving" and no "Draft" in the row');
    $bm = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM audit_charge_monitoring WHERE category='EMPLOYEE'")); $bmBefore = (int)$bm['c'];
    $req('audit', 'charges_monitoring.php?view=bulk&type=EMPLOYEE', ['action' => 'save_bulk_records', 'category' => 'EMPLOYEE', 'location' => 'HO', 'rows' => [['transaction_date' => date('Y-m-d'), 'ho_department' => 'HR', 'control_no' => 'BE1', 'employee_name' => 'Bulk Emp', 'charge_amount' => 150]]]);
    $er = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM audit_charge_monitoring WHERE category='EMPLOYEE' AND control_no='BE1'"));
    ok($er && $er['billing_status'] === null && $er['status'] === 'DRAFT', 'D3 EMPLOYEE bulk stays Draft with billing_status NULL (' . json_encode($er ? [$er['billing_status'], $er['status']] : null) . ')');
    [, $rec] = $req('audit', 'charges_monitoring.php?view=records&type=EMPLOYEE&status=DRAFT');
    [, $edr] = $req('audit', 'charges_monitoring.php?view=records&record=' . (int)($er['id'] ?? 0));
    $edrHead = preg_match('#id="recordDrawerTitle".{0,900}#s', $edr, $eh) ? $eh[0] : ''; // the drawer header only: the page also lists other records, whose Employee copies are "For Receiving" since V2.1003
    ok($er && $edrHead !== '' && strpos($tr($rec, $er['record_no']), 'For Receiving') === false && preg_match('#class="pill [^"]*">Draft</span>#', $edrHead) && strpos($edrHead, 'For Receiving') === false, 'D3b EMPLOYEE bulk row: Records list never "For Receiving" (list Status column = employee status by design); drawer shows Draft');
    [, $dr] = $req('billing', 'charges_monitoring.php?view=billing&record=' . (int)$bk[0]['id']);
    ok($bk && strpos($dr, 'For Receiving') !== false, 'D4 drawer header shows "For Receiving"');
    [, $bl] = $req('billing', 'live_notifications.php?modules=CHARGES');
    ok($bk && strpos($bl, $bk[0]['record_no']) !== false && strpos($bl, $bk[1]['record_no']) !== false, 'D5 Billing bell contains both bulk record numbers');

    /* D6-D8: System Admin ACTING AS a Billing user (session keeps target identity + ordesk_admin_actor/mode keys, as admin_user_control.php:189-201) */
    mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES (1,'Sys Admin','admin@test.local','ADMIN','ADMIN','','ACTIVE')"); // pacc_enforce() needs the actor to exist + be ACTIVE
    $U['actas'] =$U['billing'] + ['ordesk_admin_actor' => ['user_id' => 1, 'full_name' => 'Sys Admin', 'email' => 'admin@test.local', 'role' => 'ADMIN', 'department' => 'ADMIN', 'branch' => '', 'sc_tag' => ''], 'ordesk_admin_mode' => 'ACCESS', 'ordesk_admin_target_user_id' => 3];
    $U['actascust'] = $U['bcust'] + ['ordesk_admin_actor' => $U['actas']['ordesk_admin_actor'], 'ordesk_admin_mode' => 'ACCESS', 'ordesk_admin_target_user_id' => 11];
    $chg = function ($who, $qs) use ($req) { // CHARGE_SUBMITTED items + badge count from the live snapshot
        [$hc, $hb] = $req($who, 'live_notifications.php' . $qs); $j = json_decode($hb, true); $s = $j['snapshot'] ?? [];
        if (!$s) echo "  (D debug: $who HTTP $hc body " . substr($hb, 0, 300) . ")\n";
        return [array_filter((array)($s['items'] ?? []), function ($i) { return ($i['kind'] ?? '') === 'CHARGE_SUBMITTED'; }), (int)($s['actionable_count'] ?? -1), count((array)($s['items'] ?? []))];
    };
    foreach (['' => 'no modules param', '?modules=CHARGES' => 'modules=CHARGES', '?modules=JOBS,BILLING,CARD' => 'modules=JOBS,BILLING,CARD'] as $qs => $lbl) {
        [$it, $cnt] = $chg('actas', $qs);
        ok(count($it) >= 2 && !array_diff(array_column($it, 'module'), ['CHARGES']), "D6 acting-as Billing 1, $lbl: CHARGE_SUBMITTED present, module CHARGES (items " . count($it) . ", actionable $cnt)");
    }
    [$it] = $chg('actascust', '?modules=CHARGES');
    ok(count($it) >= 2, 'D8 acting-as Billing user with Custom Access AUDIT=NONE still gets CHARGE_SUBMITTED (items ' . count($it) . ')');

    /* E: Draft / Submit, Draft privacy, Billing-received counting rule, duplicate rule (John 2026-12-02) */
    $U['sysadmin'] = ['user_id' => 1, 'email' => 'admin@test.local', 'full_name' => 'Sys Admin', 'role' => 'ADMIN', 'department' => 'ADMIN', 'branch' => ''];
    $entryUrl = 'charges_monitoring.php?view=entry&type=LOST_PRODUCT';
    // dashboard.php overwrites its Audit "Charges This Month" card (cards reset at the department fallback), so the card is not rendered; the DB-side count below is the rule it uses.
    $card = function () use (&$counted) { return $counted(); };
    $counted = function () use ($conn) { return (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM audit_charge_monitoring WHERE report_year=YEAR(CURDATE()) AND report_month=MONTH(CURDATE()) AND status NOT IN ('CANCELLED','REVERSED') AND (billing_status IS NULL OR billing_status IN ('SUBMITTED','PENDING_LINK','RECEIVED','APPROVED')) AND COALESCE(charge_status,'')<>'CANCEL'"))[0]; };
    $rawMonth = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM audit_charge_monitoring WHERE report_year=YEAR(CURDATE()) AND report_month=MONTH(CURDATE()) AND status NOT IN ('CANCELLED','REVERSED')"))[0];
    $home0 = $card();
    $homeSrc = (string)file_get_contents($root . '/dashboard.php');
    ok($home0 <= $rawMonth && preg_match('#FROM audit_charge_monitoring WHERE report_year=YEAR\(CURDATE\(\)\)[^;]*acm_counted_sql\(#', $homeSrc) === 1, "E0 Home 'Charges This Month' query uses the shared counted rule (counted $home0 of $rawMonth)");

    $req('acct', $entryUrl, $entry('OMOA', 'Dan Draft', 210) + ['save_mode' => 'DRAFT']);
    $dd = $row("employee_name='Dan Draft'"); $ddm = $dd ? $mirror($dd['id']) : null;
    ok($dd && $dd['billing_status'] === 'DRAFT' && $dd['status'] === 'DRAFT' && (int)$dd['created_by'] === 7 && $ddm && $ddm['billing_status'] === 'DRAFT', 'E1 Draft button -> billing_status DRAFT (charge + linked copy), author = creator');
    $see = function ($who, $view) use ($req, $dd) { return strpos($req($who, 'charges_monitoring.php?view=' . $view . '&record=' . (int)$dd['id'])[1], $dd['record_no']) !== false; };
    ok($see('acct', 'my') && $see('sysadmin', 'records'), 'E2 author and System Admin can open the Draft');
    ok(!$see('audit', 'records') && !$see('billing', 'records') && !$see('cash', 'my') && !$see('omoa', 'records'), 'E3 Audit, Billing, another section and the branch cannot see the Draft');
    [, $qd3] = $req('billing', 'charges_monitoring.php?view=billing&type=ALL'); [, $bb3] = $req('billing', 'live_notifications.php?modules=CHARGES'); [, $ba3] = $req('audit', 'live_notifications.php?modules=CHARGES');
    ok($dd && strpos($qd3 . $bb3 . $ba3, $dd['record_no']) === false, 'E4 Draft is not in Billing Review and fires no Billing/Audit bell');
    [$ce, $pe] = $req('acct', $entryUrl . '&record=' . (int)$dd['id'] . '&edit=1');
    ok($ce === 200 && strpos($pe, 'value="SUBMITTED"') !== false && strpos($pe, '>Draft</button>') !== false && strpos($pe, '>Submit</button>') !== false && strpos($pe, 'Save &amp; Post') === false && strpos($pe, 'allow_duplicate') === false, "E5 author reopens the Draft: Draft + Submit buttons, no Save & Post, no Allow duplicate for non-Audit (HTTP $ce)");
    ok(strpos($req('audit', $entryUrl)[1], 'allow_duplicate') !== false, 'E5b Allow duplicate checkbox is shown to Audit');
    $req('acct', $entryUrl, $entry('OMOA', 'Dan Draft', 220) + ['record_id' => $dd['id'], 'save_mode' => 'DRAFT']);
    $d2 = $row('id=' . (int)$dd['id']);
    ok($d2['billing_status'] === 'DRAFT' && abs((float)$d2['charge_amount'] - 220) < 0.01, 'E6 author edits own Draft and it stays a Draft');
    $req('cash', $entryUrl, $entry('OMOA', 'Hijack', 230) + ['record_id' => $dd['id'], 'save_mode' => 'SUBMITTED']);
    $req('audit', $entryUrl, $entry('OMOA', 'Hijack', 230) + ['record_id' => $dd['id'], 'save_mode' => 'SUBMITTED']);
    $d2 = $row('id=' . (int)$dd['id']);
    ok($d2['billing_status'] === 'DRAFT' && abs((float)$d2['charge_amount'] - 220) < 0.01 && $d2['employee_name'] === 'Dan Draft', 'E7 another user / Audit cannot edit or submit someone else\'s Draft');
    $req('cash', $entryUrl, $entry('OMOA', 'Other Sub', 220));
    ok($row("employee_name='Other Sub'") !== null, "E8 duplicate check ignores another user's Draft (same amount accepted)");

    $c0 = $card();
    $req('acct', $entryUrl, $entry('OMOA', 'Dan Draft', 225) + ['record_id' => $dd['id'], 'save_mode' => 'SUBMITTED']);
    $d3 = $row('id=' . (int)$dd['id']); $m3 = $mirror($dd['id']);
    ok($d3['billing_status'] === 'SUBMITTED' && $d3['status'] === 'DRAFT' && $m3 && $m3['billing_status'] === 'PENDING_LINK', 'E9 author submits the Draft -> SUBMITTED, copy For Receiving');
    ok((string)$d3['billing_at'] !== '', 'E9b submit from Draft stamps billing_at (bell time)');
    [, $qd4] = $req('billing', 'charges_monitoring.php?view=billing&type=ALL'); [, $bb4] = $req('billing', 'live_notifications.php?modules=CHARGES');
    ok(strpos($qd4, $dd['record_no']) !== false && strpos($bb4, $dd['record_no']) !== false, 'E10 after Submit the charge is in Billing Review and the Billing bell fires');
    ok($card() === $c0 + 2, 'E11 a SUBMITTED charge + its Employee copy count on Home at once (+2), no wait for Receive');
    $ec = mysqli_fetch_assoc(mysqli_query($conn, "SELECT c.id FROM audit_charge_monitoring c JOIN audit_charge_details_links l ON l.employee_charge_id=c.id WHERE l.financial_charge_id=" . (int)$dd['id']));
    $ecPage = $req('audit', 'charges_monitoring.php?view=records&record=' . (int)($ec['id'] ?? 0))[1];
    ok(strpos($ecPage, 'For Receiving') !== false && strpos($ecPage, 'Pending Billing') === false, 'E11b the linked copy shows "For Receiving", not "Pending Billing" or "Approved (legacy)"');
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_receive', 'record_id' => $dd['id']]);
    $d4 = $row('id=' . (int)$dd['id']); $m4 = $mirror($dd['id']);
    ok($d4['billing_status'] === 'RECEIVED' && $m4['billing_status'] === 'RECEIVED' && $card() === $c0 + 2 && $card() === $counted(), 'E12 Receive does not double count on Home (still +2)');
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_return', 'record_id' => $dd['id'], 'reason' => 'Amount does not match']);
    $m5 = $mirror($dd['id']);
    ok($row('id=' . (int)$dd['id'])['billing_status'] === 'RETURNED' && $m5['billing_status'] === 'RETURNED_LINK' && $card() === $c0, 'E13 Return after Receive removes both from Home counts');
    $req('acct', 'charges_monitoring.php', ['action' => 'billing_resubmit', 'record_id' => $dd['id']]);
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_receive', 'record_id' => $dd['id']]);
    $req('billing', 'charges_monitoring.php', ['action' => 'billing_approve_noar', 'record_id' => $dd['id']]);
    $m6 = $mirror($dd['id']);
    ok($row('id=' . (int)$dd['id'])['billing_status'] === 'APPROVED' && $m6['billing_status'] === 'APPROVED' && $card() === $c0 + 2, 'E14 Approve after Receive does not double count (still +2)');

    $req('acct', $entryUrl, $entry('OMOA', 'Dup Try', 250) + ['allow_duplicate' => 1]);
    ok($row("employee_name='Dup Try'") === null, 'E15 non-Audit cannot override the duplicate check (allow_duplicate ignored)');
    ok(strpos($req('acct', $entryUrl)[1], 'Possible duplicate found. Check Records or ask Audit.') !== false, 'E15b non-Audit duplicate message');
    $req('audit', $entryUrl, $entry('OMOA', 'Dup Audit', 250) + ['allow_duplicate' => 1]);
    ok($row("employee_name='Dup Audit'") !== null, 'E16 Audit can still allow a reviewed duplicate');

    /* F: Round 2 - real dashboard cards + dashboard xlsx source, Bulk Entry, Records export, Import (John 2026-12-02) */
    $badF = function ($b) { return (bool)preg_match('#(Warning|Fatal error|Notice|Deprecated|Uncaught)\b#', $b); };
    $dash = function () use ($req, $badF) {
        [$c, $h] = $req('audit', 'audit_dashboard.php');
        $g = function ($label) use ($h) { return preg_match('#<span>' . $label . '</span><strong[^>]*>₱([\d,]+\.\d\d)</strong><small>([\d,]+) records#u', $h, $m) ? [(float)str_replace(',', '', $m[1]), (int)str_replace(',', '', $m[2])] : null; };
        return ['code' => $c, 'bad' => $badF($h), 'total' => $g('Total Charges'), 'emp' => $g('Employee Charges')];
    };
    $same = function ($x, $y) { return $x && $y && abs($x[0] - $y[0]) < 0.01 && $x[1] === $y[1]; };
    $delta = function ($x, $y, $amt, $recs) { return $x && $y && abs(($y[0] - $x[0]) - $amt) < 0.01 && ($y[1] - $x[1]) === $recs; };
    $xlAll = function ($body) { // all text inside an xlsx (shared strings + sheets); raw body if not a zip
        if (substr($body, 0, 2) !== 'PK') return $body;
        $t = tempnam(sys_get_temp_dir(), 'chkx'); file_put_contents($t, $body); $z = new ZipArchive(); $out = '';
        if ($z->open($t) === true) { for ($i = 0; $i < $z->numFiles; $i++) $out .= $z->getFromIndex($i); $z->close(); }
        @unlink($t); return $out;
    };
    $dashX = function () use ($req, $xlAll) { return $xlAll($req('audit', 'audit_dashboard.php?export=xlsx')[1]); };
    $sub = function ($name, $amt) use ($req, $entry, $entryUrl, $row) { $req('acct', $entryUrl, $entry('OMOA', $name, $amt) + ['save_mode' => 'SUBMITTED']); return $row("employee_name='$name'"); };
    $act = function ($a, $r, $x = []) use ($req) { $req('billing', 'charges_monitoring.php', ['action' => $a, 'record_id' => $r['id']] + $x); };

    $d0 = $dash();
    ok($d0['code'] === 200 && !$d0['bad'] && $d0['total'] && $d0['emp'], 'F0 audit_dashboard renders 200, no PHP warnings, Total + Employee cards parsed (' . json_encode([$d0['code'], $d0['total'], $d0['emp']]) . ')');
    $fa = $sub('Fay Flow', 300); $fb = $sub('Gina Return', 150);
    $d1 = $dash(); $x1 = $dashX();
    ok($fa && $fb && $delta($d0['total'], $d1['total'], 450, 2) && $delta($d0['emp'], $d1['emp'], 450, 2) && strpos($x1, $fa['record_no']) !== false, 'F1 Submit (300 + 150) -> Total +450/+2 records and Employee +450/+2 at once, dashboard xlsx lists them (' . json_encode([$d0['total'], $d1['total'], $d0['emp'], $d1['emp']]) . ')');
    $act('billing_receive', $fa);
    $d2 = $dash(); $x2 = $dashX();
    ok($same($d1['total'], $d2['total']) && $same($d1['emp'], $d2['emp']) && substr_count($x2, $fa['record_no']) >= 1, 'F2 Receive -> cards unchanged (already counted at submit, no double count)');
    $act('billing_approve_noar', $fa);
    $d3 = $dash(); ok($same($d2['total'], $d3['total']) && $same($d2['emp'], $d3['emp']), 'F3 Approve after Receive -> cards unchanged (no double count)');
    $act('billing_receive', $fb); $d4 = $dash();
    ok($same($d3['total'], $d4['total']) && $same($d3['emp'], $d4['emp']), 'F4 second charge Received -> cards unchanged');
    $act('billing_return', $fb, ['reason' => 'Wrong employee']); $d5 = $dash(); $x5 = $dashX();
    ok($delta($d4['total'], $d5['total'], -150, -1) && $delta($d4['emp'], $d5['emp'], -150, -1) && strpos($x5, $fb['record_no']) === false && strpos($x5, $fa['record_no']) !== false, 'F5 Return -> second charge leaves both cards (-150/-1) and dashboard xlsx, first still counted');
    $d5b = $dash(); ok(!$d5b['bad'], 'F5b dashboard still no PHP warnings');

    /* Bulk Entry (financial, location HO) -> SUBMITTED -> Receive counted once -> Return uncounted */
    $bk9 = array_replace($bb0, ['control_no' => 'BK9', 'charge_amount' => 410]); $bk10 = array_replace($bb0, ['control_no' => 'BK10', 'charge_amount' => 90]);
    $req('audit', 'charges_monitoring.php?view=bulk&type=LOST_PRODUCT', ['action' => 'save_bulk_records', 'category' => 'LOST_PRODUCT', 'location' => 'HO', 'rows' => [$bk9, $bk10]]);
    $g9 = $row("control_no='BK9'"); $g10 = $row("control_no='BK10'");
    $e0 = $dash();
    ok($g9 && $g10 && $g9['billing_status'] === 'SUBMITTED' && $delta($d5['total'], $e0['total'], 500, 2), 'F6 Bulk rows saved -> SUBMITTED and counted in Total Charges at once (+500/+2) ' . json_encode([$g9['charge_amount'] ?? null, $g10['charge_amount'] ?? null, $g9['status'] ?? null]));
    $act('billing_receive', $g9); $act('billing_receive', $g10); $e1 = $dash();
    ok($same($e0['total'], $e1['total']) && $same($d5['emp'], $e1['emp']), 'F7 Bulk Receive x2 -> Total unchanged (no double count), Employee card unchanged (no employee name) ' . json_encode([$e0['total'], $e1['total'], $d5['emp'], $e1['emp']]));
    $act('billing_return', $g10, ['reason' => 'Bad qty']); $e2 = $dash();
    ok($delta($e0['total'], $e2['total'], -90, -1), 'F8 Bulk Return -> the returned row (90) leaves the total, the other (410) stays ' . json_encode([$e0['total'], $e2['total']]));
    $act('billing_approve_noar', $g9); $e3 = $dash(); ok($same($e2['total'], $e3['total']), 'F9 Bulk Approve -> unchanged');

    /* H (V2.1004): Charges Status dropdown = Completed / Cancel only; Reversal = Audit-only "Reverse" action (status REVERSED, amount stays positive); Cancel is not counted but listed */
    $copyAmt = function ($id) use ($conn) { return (float)mysqli_fetch_row(mysqli_query($conn, "SELECT c.charge_amount FROM audit_charge_monitoring c JOIN audit_charge_details_links l ON l.employee_charge_id=c.id WHERE l.financial_charge_id=" . intval($id)))[0]; };
    $pageH = $req('acct', $entryUrl)[1];
    ok(strpos($pageH, '<option value="COMPLETED" selected>Completed</option>') !== false && strpos($pageH, '<option value="CANCEL">Cancel</option>') !== false && strpos($pageH, 'value="REVERSAL"') === false && strpos($pageH, '>Reversal<') === false && strpos($pageH, 'Active, deducted') === false, 'H1 New Entry: Charges Status is a Completed (default) / Cancel dropdown, no Reversal option');
    $req('acct', $entryUrl, $entry('OMOA', 'Bad Status', 111) + ['charge_status' => 'BOGUS']);
    ok($row("employee_name='Bad Status'") === null, 'H2 server whitelist: an unknown Charges Status is rejected, nothing saved');
    $req('acct', $entryUrl, $entry('OMOA', 'Bad Reversal', 111) + ['charge_status' => 'REVERSAL']);
    ok($row("employee_name='Bad Reversal'") === null, 'H3 Reversal is no longer a Charges Status: posting it is rejected, nothing saved');
    $h0 = $dash();
    $req('acct', $entryUrl, $entry('OMOA', 'Rex Reversal', 111)); $hr = $row("employee_name='Rex Reversal'");
    $h1 = $dash();
    ok($hr && $hr['charge_status'] === 'COMPLETED' && abs((float)$hr['charge_amount'] - 111) < 0.01 && $delta($h0['total'], $h1['total'], 111, 1) && $delta($h0['emp'], $h1['emp'], 111, 1), 'H4 submitted 111 counts +111 on Total Charges and Employee Charges at once (before any Reverse)');
    $rev = function ($who, $r, $reason = 'Wrong entry H5') use ($req) { $req($who, 'charges_monitoring.php', ['action' => 'reverse_record', 'record_id' => $r['id'], 'reason' => $reason]); };
    $rev('acct', $hr); $rev('billing', $hr); $rev('audit', $hr, ''); $hrN = $row('id=' . (int)$hr['id']); $h1b = $dash();
    ok($hrN['status'] !== 'REVERSED' && $same($h1['total'], $h1b['total']) && $same($h1['emp'], $h1b['emp']), 'H5 Reverse is Audit-only: the Accounting submitter and Billing are rejected, and Audit without a reason is rejected; nothing changes');
    $rev('audit', $hr); $hrR = $row('id=' . (int)$hr['id']); $h2 = $dash(); $hx = $dashX();
    $cpR = mysqli_fetch_assoc(mysqli_query($conn, "SELECT c.status,c.charge_amount FROM audit_charge_monitoring c JOIN audit_charge_details_links l ON l.employee_charge_id=c.id WHERE l.financial_charge_id=" . (int)$hr['id']));
    ok($hrR['status'] === 'REVERSED' && abs((float)$hrR['charge_amount'] - 111) < 0.01 && $cpR && $cpR['status'] === 'REVERSED' && abs((float)$cpR['charge_amount'] - 111) < 0.01 && $same($h0['total'], $h2['total']) && $same($h0['emp'], $h2['emp']) && strpos($hx, $hr['record_no']) === false, 'H6 Audit Reverse on a SUBMITTED charge: original row kept (amount 111, status REVERSED) on the charge AND its Employee copy; Total Charges and Employee Charges drop 111 / 1 record at once; absent from the dashboard xlsx ' . json_encode([$h1['total'], $h2['total'], $h1['emp'], $h2['emp']]));
    $pgA = $req('audit', 'charges_monitoring.php?view=records&type=ALL&record=' . (int)$hr['id'])[1]; $pgB = $req('billing', 'charges_monitoring.php?view=records&type=ALL&record=' . (int)$hr['id'])[1];
    $pA = strpos($pgA, '<b>Reverse</b>'); $pC = strpos($pgA, '<b>Create Submitted</b>');
    ok($pA !== false && $pC !== false && $pA < $pC && strpos($pgA, 'Wrong entry H5') !== false, 'H7 record History lists the Reverse (with its reason) above the original Create entry');
    ok(strpos($pgB, '>Reversal</span>') !== false && strpos($pgB, 'Reversal reason:') !== false && strpos($pgB, 'Wrong entry H5') !== false && strpos($pgB, 'Receive Charge') === false, 'H7b Billing record view shows the "Reversal" chip + the reason and offers no Receive / Return / Approve');
    $bellItems = function ($who) use ($req) { $j = json_decode($req($who, 'live_notifications.php?modules=CHARGES')[1], true); return array_values(array_filter((array)($j['snapshot']['items'] ?? []), function ($i) { return ($i['kind'] ?? '') === 'CHARGE_REVERSED'; })); };
    $bRev = array_filter($bellItems('billing'), function ($i) use ($hr) { return strpos(json_encode($i), $hr['record_no']) !== false; });
    ok(count($bRev) === 1 && strpos(json_encode(array_values($bRev)), 'Wrong entry H5') !== false, 'H7c Billing bell: one "Charge reversed by Audit" row (main charge only, not its Employee copy) carrying the reason');
    $req('audit', $entryUrl, $entry('OMOA', 'Jh RevDraft', 33) + ['save_mode' => 'DRAFT']); $rv1 = $row("employee_name='Jh RevDraft'"); $rev('audit', $rv1); $rv1b = $row('id=' . (int)$rv1['id']);
    ok($rv1 && $rv1b['status'] === 'DRAFT', 'H7d a Draft (not submitted) cannot be reversed');
    $req('acct', $entryUrl, $entry('OMOA', 'Cora Cancel', 73) + ['charge_status' => 'CANCEL']); $hc = $row("employee_name='Cora Cancel'");
    $h2c = $dash();
    ok($hc && $hc['charge_status'] === 'CANCEL' && abs((float)$hc['charge_amount'] - 73) < 0.01 && $same($h2['total'], $h2c['total']) && $same($h2['emp'], $h2c['emp']), 'H8 Cancel: amount NOT counted in Total or Employee Charges');
    ok($hc && strpos($req('audit', 'charges_monitoring.php?view=records&type=ALL&search=Cora')[1], $hc['record_no']) !== false, 'H8b Cancel: the record is still listed in Records');
    $req('acct', $entryUrl, $entry('OMOA', 'Ed Edit', 61) + ['save_mode' => 'DRAFT']); $he = $row("employee_name='Ed Edit'");
    $editPg = $req('acct', $entryUrl . '&record=' . (int)$he['id'] . '&edit=1')[1]; // fetched before the forged Reversal post: a rejected post re-renders its typed value
    $req('acct', $entryUrl, $entry('OMOA', 'Ed Edit', 61) + ['save_mode' => 'DRAFT', 'record_id' => $he['id'], 'charge_status' => 'REVERSAL']); $he2 = $row('id=' . (int)$he['id']);
    ok($he && $he['charge_status'] === 'COMPLETED' && abs((float)$he['charge_amount'] - 61) < 0.01 && $he2['charge_status'] === 'COMPLETED' && abs((float)$he2['charge_amount'] - 61) < 0.01 && abs($copyAmt($he['id']) - 61) < 0.01, 'H9 existing Draft switched to Reversal is rejected: charge and copy stay Completed +61');
    ok(strpos($editPg, 'value="REVERSAL"') === false && strpos($editPg, 'value="-61') === false, 'H10 Edit form has no Reversal option and never shows a negative amount');
    $req('acct', $entryUrl, $entry('OMOA', 'Ed Edit', 61) + ['save_mode' => 'DRAFT', 'record_id' => $he['id'], 'charge_status' => 'CANCEL']);
    ok($row('id=' . (int)$he['id'])['charge_status'] === 'CANCEL' && abs((float)$row('id=' . (int)$he['id'])['charge_amount'] - 61) < 0.01 && abs($copyAmt($he['id']) - 61) < 0.01, 'H10b Draft changed to Cancel keeps +61 on charge and copy');
    $req('acct', $entryUrl, $entry('OMOA', 'Ed Edit', 61) + ['save_mode' => 'DRAFT', 'record_id' => $he['id'], 'charge_status' => 'COMPLETED']);
    ok(abs((float)$row('id=' . (int)$he['id'])['charge_amount'] - 61) < 0.01 && abs($copyAmt($he['id']) - 61) < 0.01, 'H10c changed back to Completed -> +61 on charge and copy');
    ok(strpos($req('audit', 'charges_monitoring.php?view=bulk&type=EMPLOYEE')[1], 'chargeStatuses:{"COMPLETED":"Completed","CANCEL":"Cancel"}') !== false, 'H11 Bulk Entry (Employee) Charges Status is the same two-option dropdown');

    /* Export from Records: other users' Draft absent; author/System Admin policy */
    $req('acct', $entryUrl, $entry('OMOA', 'Eve Export', 260) + ['save_mode' => 'DRAFT']);
    $ev = $row("employee_name='Eve Export'");
    $exp = function ($who) use ($req, $xlAll, $ev) { [$c, $b] = $req($who, 'charges_monitoring.php?export=xlsx&type=ALL&view=' . ($who === 'acct' ? 'my' : 'records')); /* same URL the Export Filtered Excel button builds */ return [$c, substr($b, 0, 2) === 'PK', strpos($xlAll($b), $ev['record_no']) !== false, $b]; };
    $res = []; foreach (['audit', 'billing', 'cash', 'omoa', 'acct', 'sysadmin'] as $w) $res[$w] = $exp($w);
    ok($ev && $ev['billing_status'] === 'DRAFT', 'F10 seed: Eve Export is a Draft');
    ok(!$res['audit'][2] && !$res['billing'][2] && !$res['cash'][2] && !$res['omoa'][2], "F11 another user's Draft is NOT in the export (audit/billing/cash/branch) " . json_encode(array_map(function ($r) { return [$r[0], $r[1], $r[2]]; }, $res)));
    echo '  (F12 INFO export policy as coded: author acct HTTP ' . $res['acct'][0] . ' xlsx=' . (int)$res['acct'][1] . ' hasOwnDraft=' . (int)$res['acct'][2] . '; System Admin HTTP ' . $res['sysadmin'][0] . ' xlsx=' . (int)$res['sysadmin'][1] . ' hasDraft=' . (int)$res['sysadmin'][2] . ")\n";
    ok($res['audit'][1] && $res['acct'][1] && $res['sysadmin'][1], 'F13 export returns a real xlsx for audit, author and System Admin (no PHP warning prefix)');

    /* Import path: 5-sheet workbook, one LOST PRODUCT row; imported (legacy NULL billing_status) rows count on the dashboard */
    $impDir = $root . '/uploads/audit_charge_imports'; $impBefore = glob($impDir . '/*.xlsx') ?: [];
    $hdr = ['YEAR', 'MONTH', 'SW/OCAMPOS', 'AREA/H.O', 'BRANCH/SECTION', 'DATE OF INVENTORY', 'CTRL NO', 'COMPANY', 'CODE', 'QTY', 'CHARGES AMOUNT'];
    $cellx = function ($ci, $ri, $v) { $r = chr(65 + $ci) . $ri; return is_numeric($v) ? "<c r=\"$r\"><v>$v</v></c>" : "<c r=\"$r\" t=\"inlineStr\"><is><t>" . htmlspecialchars($v) . "</t></is></c>"; };
    $sheetx = function ($rows) use ($cellx) { $x = ''; foreach ($rows as $ri => $r) { $x .= '<row r="' . ($ri + 1) . '">'; foreach ($r as $ci => $v) $x .= $cellx($ci, $ri + 1, $v); $x .= '</row>'; } return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $x . '</sheetData></worksheet>'; };
    $wb = ['EMPLOYEE CHARGES MONITORING', 'LOST PRODUCT', 'SR', 'ACCOUNTABILITY', 'OTHER CHARGES'];
    $xf = tempnam(sys_get_temp_dir(), 'chki') . '.xlsx'; $z = new ZipArchive(); $z->open($xf, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $sh = ''; $rl = '';
    foreach ($wb as $i => $n) {
        $sh .= '<sheet name="' . $n . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>'; $rl .= '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . ($i + 1) . '.xml"/>';
        $rows = [$hdr]; if ($n === 'LOST PRODUCT') $rows[] = [(int)date('Y'), (int)date('n'), 'SW', 'OFJI', 'OMOA', date('Y-m-d'), 'IMPF1', '', 'RING-1', 1, 77];
        $z->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $sheetx($rows));
    }
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sh . '</sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rl . '</Relationships>');
    $z->close();
    $up = function ($post) use (&$U, $port, $xf) {
        $b = 'bnd' . bin2hex(random_bytes(6)); $body = '';
        foreach ($post + ['csrf_token' => 'testcsrf'] as $k => $v) $body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
        if (isset($post['action']) && $post['action'] === 'upload_import') $body .= "--$b\r\nContent-Disposition: form-data; name=\"import_file\"; filename=\"charges.xlsx\"\r\nContent-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\r\n\r\n" . file_get_contents($xf) . "\r\n";
        $body .= "--$b--\r\n";
        $o = ['http' => ['method' => 'POST', 'header' => "X-Test-User: " . json_encode($U['audit']) . "\r\nContent-Type: multipart/form-data; boundary=$b\r\n", 'content' => $body, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60]];
        $rb = @file_get_contents("http://127.0.0.1:$port/charges_monitoring.php", false, stream_context_create($o)); $hd = $http_response_header ?? [];
        return [preg_match('#HTTP/\S+ (\d+)#', $hd[0] ?? '', $m) ? (int)$m[1] : 0, (string)$rb, implode("\n", $hd)];
    };
    $g0 = $dash();
    [$uc, $ub] = $up(['action' => 'upload_import']);
    $batch = (int)mysqli_fetch_row(mysqli_query($conn, 'SELECT COALESCE(MAX(id),0) FROM audit_charge_monitoring_import_batches'))[0];
    $prev = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) n, SUM(validation_status='ERROR') e FROM audit_charge_monitoring_import_rows WHERE batch_id=$batch"));
    ok($batch > 0 && (int)$prev['n'] === 1 && (int)$prev['e'] === 0 && !$badF($ub), "F14 import upload builds a preview with 1 clean row (HTTP $uc, batch $batch, rows " . json_encode($prev) . ')');
    [$cc, $cb] = $up(['action' => 'commit_import', 'batch_id' => $batch, 'import_mode' => 'upsert']);
    $ir = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM audit_charge_monitoring WHERE control_no='IMPF1' ORDER BY id DESC LIMIT 1"));
    ok($ir && $ir['billing_status'] === null && $ir['status'] === 'POSTED' && abs((float)$ir['charge_amount'] - 77) < 0.01 && !$badF($cb), 'F15 import commit saved the row as legacy POSTED, billing_status NULL (HTTP ' . $cc . ', row ' . json_encode($ir ? [$ir['billing_status'], $ir['status'], $ir['charge_amount']] : null) . ')');
    $g1 = $dash(); ok($delta($g0['total'], $g1['total'], 77, 1) && !$g1['bad'], 'F16 imported legacy row counts in Total Charges (+77 / +1)');
    [$ic, $ib] = $req('audit', 'charges_monitoring.php?view=import&batch=' . $batch); ok($ic === 200 && !$badF($ib), "F17 import page 200 without PHP warnings (HTTP $ic)");
    /* J (V2.1003 deep test, John 2026-12-02): Audit submit, Reversal/Cancel, Return/Resubmit, Bulk EMPLOYEE statuses, Retail visibility, import REVERSE/CANCEL, backfill SQL, bell, edit-after-approval */
    $dn = function ($qs = '') use ($req, $badF) { // like $dash() but negative-safe and with the category cards; $qs picks Monthly / Quarterly
        [$c, $h] = $req('audit', 'audit_dashboard.php' . $qs);
        $g = function ($label) use ($h) { return preg_match('#<span>' . $label . '</span><strong[^>]*>₱(-?[\d,]+\.\d\d)</strong><small>([\d,]+) records#u', $h, $m) ? [(float)str_replace(',', '', $m[1]), (int)str_replace(',', '', $m[2])] : null; };
        return ['code' => $c, 'bad' => $badF($h), 'total' => $g('Total Charges'), 'emp' => $g('Employee Charges'), 'lost' => $g('Lost Product'), 'sr' => $g('SR Charges'), 'acc' => $g('Accountability'), 'oth' => $g('Other Charges')];
    };
    $recon = function ($d) { foreach (['total', 'lost', 'sr', 'acc', 'oth'] as $k) if (!$d[$k]) return false; return abs($d['total'][0] - ($d['lost'][0] + $d['sr'][0] + $d['acc'][0] + $d['oth'][0])) < 0.01 && $d['total'][1] === $d['lost'][1] + $d['sr'][1] + $d['acc'][1] + $d['oth'][1]; };
    $jc = function ($n) { return 'JX' . substr(md5($n), 0, 8); };
    $js = function ($who, $name, $amt, $st = 'COMPLETED', $mode = 'SUBMITTED') use ($req, $entry, $entryUrl, $row, $jc) { $req($who, $entryUrl, $entry('OMOA', $name, $amt) + ['charge_status' => $st, 'save_mode' => $mode, 'control_no' => $jc($name)]); return $row("employee_name='$name'"); };
    $cpid = function ($id) use ($conn) { return (int)(mysqli_fetch_row(mysqli_query($conn, "SELECT employee_charge_id FROM audit_charge_details_links WHERE financial_charge_id=" . (int)$id))[0] ?? 0); };
    $snap = function () use ($conn) { $o = []; $q = mysqli_query($conn, "SELECT id,billing_status,status,charge_status,charge_amount FROM audit_charge_monitoring ORDER BY id"); while ($q && $r = mysqli_fetch_assoc($q)) $o[$r['id']] = $r; return $o; };
    $xhas = function ($x, $rec, $amt) { return strpos($x, $rec) !== false && (bool)preg_match('#' . preg_quote((string)$amt, '#') . '(\.0+)?(<|")#', $x); };

    /* J1-J2 (a)(b): Audit submits an Employee charge: Total + Employee + category card all +200 at once; Receive / Approve never double count */
    $j0 = $dn(); $ja = $js('audit', 'Jx Audit', 200); $jm = $ja ? $mirror($ja['id']) : null; $j1 = $dn();
    ok($ja && $ja['billing_status'] === 'SUBMITTED' && $jm && $jm['billing_status'] === 'PENDING_LINK' && $delta($j0['total'], $j1['total'], 200, 1) && $delta($j0['emp'], $j1['emp'], 200, 1) && $delta($j0['lost'], $j1['lost'], 200, 1), 'J1 Audit submits 200 -> Total, Employee and Lost Product cards +200/+1 each, same figure, before Billing acts ' . json_encode([$j0['total'], $j1['total'], $j0['emp'], $j1['emp']]));
    $act('billing_receive', $ja); $j2 = $dn(); $act('billing_approve_noar', $ja); $j2b = $dn();
    ok($same($j1['total'], $j2['total']) && $same($j1['emp'], $j2['emp']) && $same($j1['total'], $j2b['total']) && $same($j1['emp'], $j2b['emp']), 'J2 Billing Receive then Approve -> Total and Employee cards unchanged (no double count)');

    /* J3 (c): Reversal 500 -> Total, Employee, category card -500; xlsx shows the negative; Monthly/Quarterly pages agree */
    $jr = $js('audit', 'Jx Rev', 500); $j3a = $dn(); $req('audit', 'charges_monitoring.php', ['action' => 'reverse_record', 'record_id' => $jr['id'], 'reason' => 'Deep test J3']); $j3 = $dn(); $jx = $dashX(); $jrR = $row('id=' . (int)$jr['id']);
    ok($jr && $delta($j2b['total'], $j3a['total'], 500, 1) && $jrR['status'] === 'REVERSED' && abs((float)$jrR['charge_amount'] - 500) < 0.01 && abs($copyAmt($jr['id']) - 500) < 0.01 && $same($j2b['total'], $j3['total']) && $same($j2b['emp'], $j3['emp']) && $same($j2b['lost'], $j3['lost']) && strpos($jx, $jr['record_no']) === false, 'J3 Audit Reverse of a 500 charge -> the amount leaves Total/Employee/Lost Product cards (-500/-1, back to the pre-submit figures), original row + copy keep +500 / REVERSED, absent from the dashboard xlsx ' . json_encode([$j3a['total'], $j3['total'], $jr['charge_amount'] ?? null]));
    ok($recon($j3), 'J3b Total Charges card = sum of the four category cards (amount and records) after a Reversal');
    $jmn = $dn('?trend_period=monthly'); $jqt = $dn('?trend_period=quarterly'); $jyr = $dn('?trend_period=yearly');
    ok($jmn['code'] === 200 && $jqt['code'] === 200 && $jyr['code'] === 200 && !$jmn['bad'] && !$jqt['bad'] && !$jyr['bad'] && $same($jmn['total'], $j3['total']) && $same($jqt['total'], $j3['total']), 'J3c Monthly / Quarterly (and unknown "yearly") dashboard pages 200, no PHP warnings, same Total as the default view');

    /* J4 (d): Cancel -> not counted on any card or xlsx, still listed in Records (main + copy), Monthly/Quarterly agree */
    $jk = $js('audit', 'Jx Cancel', 90, 'CANCEL'); $j4 = $dn(); $jx4 = $dashX(); $jk4m = $dn('?trend_period=monthly');
    $jrec = $jk ? $req('audit', 'charges_monitoring.php?view=records&type=ALL&search=' . urlencode('Jx Cancel'))[1] : '';
    ok($jk && abs((float)$jk['charge_amount'] - 90) < 0.01 && $same($j3['total'], $j4['total']) && $same($j3['emp'], $j4['emp']) && $same($j3['lost'], $j4['lost']) && strpos($jx4, $jk['record_no']) === false && strpos($jrec, $jk['record_no']) !== false && $same($j4['total'], $jk4m['total']), 'J4 Cancel 90 -> Total/Employee/category unchanged, absent from xlsx, still in Records, Monthly page agrees');
    $jcp = $jk ? mysqli_fetch_assoc(mysqli_query($conn, "SELECT record_no FROM audit_charge_monitoring WHERE id=" . $cpid($jk['id']))) : null;
    ok($jcp && strpos($jrec, $jcp['record_no']) !== false, 'J4b the Cancel charge\'s Employee copy is listed in Records too');

    /* J5 (e): Return from SUBMITTED -> main + copy uncounted; Resubmit -> counted again; a returned Reversal resubmitted keeps its minus */
    $je = $js('audit', 'Jx Ret', 60); $j5a = $dn(); $act('billing_return', $je, ['reason' => 'Check amount']); $j5b = $dn(); $jem = $mirror($je['id']); $je1 = $row('id=' . (int)$je['id']);
    ok($je1['billing_status'] === 'RETURNED' && $jem['billing_status'] === 'RETURNED_LINK' && $delta($j5a['total'], $j5b['total'], -60, -1) && $delta($j5a['emp'], $j5b['emp'], -60, -1), 'J5 Return -> main RETURNED + copy RETURNED_LINK, both leave Total and Employee cards (-60/-1)');
    $req('audit', 'charges_monitoring.php', ['action' => 'billing_resubmit', 'record_id' => $je['id']]); $j5c = $dn(); $jem = $mirror($je['id']);
    ok($row('id=' . (int)$je['id'])['billing_status'] === 'SUBMITTED' && $jem['billing_status'] === 'PENDING_LINK' && $same($j5a['total'], $j5c['total']) && $same($j5a['emp'], $j5c['emp']), 'J5b Resubmit -> main SUBMITTED + copy For Receiving, counted again (back to the pre-return figures)');
    $jv = $js('audit', 'Jx RetRev', 40); $act('billing_return', $jv, ['reason' => 'Check']); $jv1 = $row('id=' . (int)$jv['id']);
    $req('audit', 'charges_monitoring.php', ['action' => 'reverse_record', 'record_id' => $jv['id'], 'reason' => 'Returned charge']); $jvR = $row('id=' . (int)$jv['id']);
    $req('audit', $entryUrl, $entry('OMOA', 'Jx RetRev', 40) + ['record_id' => $jv['id'], 'save_mode' => 'SUBMITTED', 'charge_status' => 'COMPLETED', 'control_no' => $jc('Jx RetRev')]);
    $jv2 = $row('id=' . (int)$jv['id']);
    ok($jv1['billing_status'] === 'RETURNED' && $jvR['status'] !== 'REVERSED' && $jv2['billing_status'] === 'SUBMITTED' && abs((float)$jv2['charge_amount'] - 40) < 0.01 && abs($copyAmt($jv['id']) - 40) < 0.01, 'J5c a RETURNED charge cannot be reversed; edited + resubmitted it stays +40 on charge and copy');

    /* J6 (f): Bulk Entry EMPLOYEE with each Charges Status */
    $b0 = $dn(); $bkE = function ($n, $amt, $st) use ($bb0, $jc) { return array_replace($bb0, ['control_no' => $jc($n), 'employee_name' => $n, 'employee_code' => 'E' . substr($jc($n), 2, 4), 'charge_amount' => $amt, 'charge_status' => $st]); };
    $req('audit', 'charges_monitoring.php?view=bulk&type=EMPLOYEE', ['action' => 'save_bulk_records', 'category' => 'EMPLOYEE', 'location' => 'HO', 'rows' => [$bkE('Jx BulkC', 120, 'COMPLETED'), $bkE('Jx BulkX', 80, 'CANCEL'), $bkE('Jx BulkR', 50, 'COMPLETED')]]);
    $req('audit', 'charges_monitoring.php?view=bulk&type=EMPLOYEE', ['action' => 'save_bulk_records', 'category' => 'EMPLOYEE', 'location' => 'HO', 'rows' => [$bkE('Jx BulkZ', 30, 'REVERSAL')]]);
    $b1 = $dn(); $bq = function ($n) use ($conn) { return mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM audit_charge_monitoring WHERE category='EMPLOYEE' AND employee_name='$n' ORDER BY id DESC LIMIT 1")); };
    $bc = $bq('Jx BulkC'); $bx = $bq('Jx BulkX'); $br = $bq('Jx BulkR');
    ok($bc && $bx && $br && $bc['charge_status'] === 'COMPLETED' && abs($bc['charge_amount'] - 120) < 0.01 && $bx['charge_status'] === 'CANCEL' && abs($bx['charge_amount'] - 80) < 0.01 && $br['charge_status'] === 'COMPLETED' && abs($br['charge_amount'] - 50) < 0.01 && $bq('Jx BulkZ') === null, 'J6 Bulk EMPLOYEE saves Completed +120, Cancel +80 (kept positive), Completed +50; a Reversal row is rejected (nothing saved) ' . json_encode([$bc['charge_amount'] ?? null, $bx['charge_amount'] ?? null, $br['charge_amount'] ?? null]));
    ok($delta($b0['emp'], $b1['emp'], 170, 2) && $same($b0['total'], $b1['total']), 'J6b Bulk EMPLOYEE: Employee card +170 (120 + 50) / +2 records (Cancel not counted), Total Charges untouched ' . json_encode([$b0['emp'], $b1['emp']]));
    $bhtml = $req('audit', 'charges_monitoring.php?view=records&type=ALL&search=' . urlencode('Jx BulkX'))[1];
    ok($bx && strpos($bhtml, $bx['record_no']) !== false, 'J6c Bulk Cancel row still listed in Records');

    /* J7 (g): Retail branch user sees a SUBMITTED charge against its branch; other branch and a Draft stay hidden; a Charges Status Cancel charge is listed */
    $jg = $js('acct', 'Jx Retail', 95); $jd = $js('acct', 'Jx RetDraft', 96, 'COMPLETED', 'DRAFT'); $jq = $js('acct', 'Jx RetCancel', 97, 'CANCEL');
    $seeR = function ($who, $r) use ($req) { return $r && strpos($req($who, 'charges_monitoring.php?view=records&type=ALL&search=' . urlencode($r['employee_name']))[1], $r['record_no']) !== false; };
    ok($jg && $seeR('omoa', $jg) && !$seeR('ogal', $jg), 'J7 SUBMITTED charge against OMOA is visible to the OMOA branch user, not to the OGAL branch user');
    ok($jd && !$seeR('omoa', $jd) && $jq && $seeR('omoa', $jq) && !$seeR('ogal', $jq), 'J7b a Draft is hidden from the branch; a Charges Status Cancel charge is listed for its own branch only');

    /* J8 (h): Excel import of REVERSE / CANCEL / negative rows: totals reconcile, no PHP warning */
    $yy = (int)date('Y'); $mm = (int)date('n'); $dd8 = date('Y-m-d');
    $jrows = [array_merge($hdr, ['CHARGES STATUS']), [$yy, $mm, 'SW', 'OFJI', 'OMOA', $dd8, 'IMPF1', '', 'RING-1', 1, 77], /* row 2 stays IMPF1 so upsert does not overwrite it by sheet row */ [$yy, $mm, 'SW', 'OFJI', 'OMOA', $dd8, 'IMPR1', '', 'RING-1', 1, 40, 'REVERSE'], [$yy, $mm, 'SW', 'OFJI', 'OMOA', $dd8, 'IMPC1', '', 'RING-1', 1, 30, 'CANCEL'], [$yy, $mm, 'SW', 'OFJI', 'OMOA', $dd8, 'IMPN1', '', 'RING-1', 1, -25, '']];
    $zj = new ZipArchive(); $zj->open($xf); $zj->addFromString('xl/worksheets/sheet2.xml', $sheetx($jrows)); $zj->close();
    $i0 = $dn(); [$uc2, $ub2] = $up(['action' => 'upload_import']);
    $batch2 = (int)mysqli_fetch_row(mysqli_query($conn, 'SELECT COALESCE(MAX(id),0) FROM audit_charge_monitoring_import_batches'))[0];
    $prev2 = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) n, SUM(validation_status='ERROR') e FROM audit_charge_monitoring_import_rows WHERE batch_id=$batch2"));
    [$cc2, $cb2] = $up(['action' => 'commit_import', 'batch_id' => $batch2, 'import_mode' => 'upsert']);
    $i1 = $dn(); $ixl = $dashX();
    $ir2 = []; $qi2 = mysqli_query($conn, "SELECT control_no,status,charge_status,charge_amount,billing_status FROM audit_charge_monitoring WHERE control_no IN ('IMPR1','IMPC1','IMPN1') ORDER BY control_no"); while ($qi2 && $r = mysqli_fetch_assoc($qi2)) $ir2[$r['control_no']] = $r;
    ok($batch2 > $batch && (int)$prev2['n'] === 4 && (int)$prev2['e'] === 0 && count($ir2) === 3 && !$badF($ub2) && !$badF($cb2) && !$i1['bad'] && $recon($i1), 'J8 import REVERSE / CANCEL / -25 rows: preview 3 clean rows, committed, no PHP warning, Total card = sum of category cards (HTTP ' . $uc2 . '/' . $cc2 . ', rows ' . json_encode($ir2) . ')');
    ok($delta($i0['total'], $i1['total'], -25, 1), 'J8b only the -25 row changes Total Charges (-25/+1); imported REVERSE / CANCEL rows (status REVERSED / CANCELLED) are not added ' . json_encode([$i0['total'], $i1['total']]));
    ok(strpos($ixl, 'IMPN1') !== false && $recon($dn('?trend_period=monthly')), 'J8c dashboard xlsx lists the imported negative row; Monthly page still reconciles');
    $jixr = $dn(); ok(!$jixr['bad'], 'J8d dashboard no PHP warnings after the import');

    /* J9 (i): backfill SQL on legacy stuck copies: fixes exactly RECEIVED / APPROVED / CANCELLED mains, idempotent, nothing else touched */
    $s1 = $js('acct', 'Jx Bf1', 11); $s2 = $js('acct', 'Jx Bf2', 12); $s3 = $js('acct', 'Jx Bf3', 13); $s4 = $js('acct', 'Jx Bf4', 14); $s5 = $js('acct', 'Jx Bf5', 15);
    $act('billing_receive', $s2); $act('billing_receive', $s3); $act('billing_approve_noar', $s3); $act('billing_return', $s5, ['reason' => 'Backfill check']);
    mysqli_query($conn, "UPDATE audit_charge_monitoring SET billing_status='CANCELLED' WHERE id=" . (int)$s4['id']);
    $stuck = [$cpid($s2['id']), $cpid($s3['id']), $cpid($s4['id'])];
    mysqli_query($conn, "UPDATE audit_charge_monitoring SET billing_status='PENDING_LINK' WHERE id IN (" . implode(',', $stuck) . ')');
    $sn0 = $snap(); $sqlF = $root . '/migrations/V2_1003_charges_copy_backfill.sql';
    exec("\"$bin/mysql.exe\" -uroot $db < \"$sqlF\"", $o1, $rc1); $sn1 = $snap(); exec("\"$bin/mysql.exe\" -uroot $db < \"$sqlF\"", $o2, $rc2); $sn2 = $snap();
    $want = [$stuck[0] => 'RECEIVED', $stuck[1] => 'APPROVED', $stuck[2] => 'CANCELLED'];
    $okFix = true; foreach ($want as $id => $bs) $okFix = $okFix && ($sn1[$id]['billing_status'] ?? '') === $bs;
    $others = true; foreach ($sn0 as $id => $r) if (!isset($want[$id]) && $r !== $sn1[$id]) $others = false;
    ok($rc1 === 0 && $okFix && $others && count($sn0) === count($sn1), 'J9 backfill SQL: stuck copies -> RECEIVED / APPROVED / CANCELLED (same as their main), every other row identical, SUBMITTED + RETURNED_LINK pairs untouched (rc ' . $rc1 . ')');
    ok($rc2 === 0 && $sn1 === $sn2, 'J9b backfill SQL is idempotent (second run changes nothing)');

    /* J10 (j): bell. Audit's own Draft rings nothing; Draft -> Submit rings Billing (also acting-as); the Billing user, not the Audit author, is notified */
    $jb = function ($who, $r) use ($req, $chg) { [$it] = $chg($who, '?modules=CHARGES'); return $r && strpos(implode(' ', array_column($it, 'title')) . json_encode($it), $r['record_no']) !== false; };
    $jy = $js('audit', 'Jy AudDraft', 55, 'COMPLETED', 'DRAFT');
    ok($jy && $jy['billing_status'] === 'DRAFT' && !$jb('billing', $jy) && !$jb('actas', $jy) && strpos($req('billing', 'live_notifications.php')[1], $jy['record_no']) === false, 'J10 Audit user\'s own Draft: no CHARGE_SUBMITTED bell for Billing (plain, acting-as, or full snapshot)');
    $req('audit', $entryUrl, $entry('OMOA', 'Jy AudDraft', 55) + ['record_id' => $jy['id'], 'save_mode' => 'SUBMITTED', 'control_no' => $jc('Jy AudDraft')]); $jy2 = $row('id=' . (int)$jy['id']);
    ok($jy2['billing_status'] === 'SUBMITTED' && (string)$jy2['billing_at'] !== '' && $jb('billing', $jy2) && $jb('actas', $jy2), 'J10b Audit Draft -> Submit: Billing bell lists it (plain and acting-as Billing); D9 re-checks it with the V2_982 columns missing');

    /* J11 (l): what happens when Reversal / Cancel is chosen on a RECEIVED / APPROVED record (INFO lines = behaviour as coded, for John to decide) */
    $lApp = $row('id=' . (int)$ja['id']); $req('audit', $entryUrl, $entry('OMOA', 'Jx Audit', 200) + ['record_id' => $ja['id'], 'charge_status' => 'REVERSAL', 'save_mode' => 'SUBMITTED', 'control_no' => $jc('Jx Audit')]);
    $lMsg = preg_match('#Only Draft records or charges returned by Billing can be edited\.#', $req('audit', $entryUrl)[1]) ? 'error message shown' : 'no message';
    $lApp2 = $row('id=' . (int)$ja['id']);
    ok($lApp2['charge_status'] === 'COMPLETED' && abs((float)$lApp2['charge_amount'] - 200) < 0.01 && $lApp2['billing_status'] === 'APPROVED', 'J11 APPROVED record: Edit -> Reversal is BLOCKED (amount/status unchanged, ' . $lMsg . ')');
    $lRec = $row('id=' . (int)$s2['id']); $req('acct', $entryUrl, $entry('OMOA', 'Jx Bf2', 12) + ['record_id' => $s2['id'], 'charge_status' => 'CANCEL', 'save_mode' => 'SUBMITTED', 'control_no' => $jc('Jx Bf2')]); $lRec2 = $row('id=' . (int)$s2['id']);
    ok($lRec2['charge_status'] === 'COMPLETED' && $lRec2['billing_status'] === 'RECEIVED', 'J11b RECEIVED record: Edit -> Cancel is BLOCKED (submitter cannot change it after Receive)');
    $jp = $js('audit', 'Jx Post', 70); $act('billing_receive', $jp); $act('billing_approve_noar', $jp); $l0 = $dn();
    $req('audit', 'charges_monitoring.php', ['action' => 'cancel_record', 'record_id' => $jp['id'], 'reason' => 'Deep test']); $lp = $row('id=' . (int)$jp['id']); $lpm = $mirror($jp['id']); $l1 = $dn();
    echo '  (J11c INFO Audit cancel_record on an APPROVED/POSTED charge: status ' . $lp['status'] . ', billing_status ' . $lp['billing_status'] . ', charge_status ' . $lp['charge_status'] . ', copy ' . json_encode($lpm) . ', Total card ' . json_encode($l0['total']) . ' -> ' . json_encode($l1['total']) . ', Employee ' . json_encode($l0['emp']) . ' -> ' . json_encode($l1['emp']) . ")\n";
    $jw = $js('audit', 'Jx Post2', 71); $act('billing_receive', $jw); $act('billing_approve_noar', $jw); $l2 = $dn();
    $req('audit', 'charges_monitoring.php', ['action' => 'reverse_record', 'record_id' => $jw['id'], 'reason' => 'Deep test']); $lw = $row('id=' . (int)$jw['id']); $l3 = $dn();
    ok($lw['status'] === 'REVERSED' && $lw['billing_status'] === 'APPROVED' && abs((float)$lw['charge_amount'] - 71) < 0.01 && $delta($l2['total'], $l3['total'], -71, -1), 'J11d Audit Reverse on an APPROVED/POSTED charge: status REVERSED, amount kept +71, Total card -71/-1 at once ' . json_encode([$l2['total'], $l3['total']]));
    $lwAgain = $lw; $req('audit', 'charges_monitoring.php', ['action' => 'reverse_record', 'record_id' => $jw['id'], 'reason' => 'Twice']); $lw2 = $row('id=' . (int)$jw['id']); $l3b = $dn();
    ok($lw2['remarks'] === $lwAgain['remarks'] && $same($l3['total'], $l3b['total']), 'J11e an already Reversed charge cannot be reversed again (no second log line, no second drop)');

    /* J12 (k): Total card can go NEGATIVE (Reversal larger than everything): pages render, no warnings, Monthly / Quarterly agree, Home card page OK */
    $big = $js('audit', 'Jx BigRev', 1000000); mysqli_query($conn, "UPDATE audit_charge_monitoring SET charge_amount=-1000000 WHERE employee_name='Jx BigRev'"); /* an imported negative adjustment row, like J8's -25 */ $n0 = $dn(); $nm = $dn('?trend_period=monthly'); $nq = $dn('?trend_period=quarterly');
    ok($n0['code'] === 200 && !$n0['bad'] && $n0['total'] && $n0['total'][0] < 0 && $same($n0['total'], $nm['total']) && $same($n0['total'], $nq['total']) && !$nm['bad'] && !$nq['bad'] && $recon($n0), 'J12 negative Total Charges (' . json_encode($n0['total']) . '): audit_dashboard Monthly + Quarterly render 200, no PHP warnings, figures agree and reconcile');
    [$hc, $hb] = $req('audit', 'dashboard.php'); ok($hc === 200 && !$badF($hb), "J12b Home dashboard.php renders 200 with no PHP warnings while Total Charges is negative (fixture Audit user gets the generic Home, no 'Charges This Month' card there; its count is the DB-checked E11/E12/E13) (HTTP $hc, heading " . (preg_match('#<h1[^>]*>(.{0,80}?)</h1>#s', $hb, $hm) ? trim(strip_tags($hm[1])) : 'none') . ', len ' . strlen($hb) . ')');
    mysqli_query($conn, "UPDATE audit_charge_monitoring SET billing_status='CANCELLED' WHERE employee_name LIKE 'Jx %'"); // keep the D7/D9 bell checks on their original data set
    @unlink($xf); foreach (array_diff(glob($impDir . '/*.xlsx') ?: [], $impBefore) as $f) @unlink($f);

    /* D7: 61 job payment checks (priority 97) + 61 Billing tickets (91) outrank the charge (90); 120-item cut at live_notifications.php:1105 */
    for ($i = 1; $i <= 61; $i++) {
        mysqli_query($conn, "INSERT INTO job_tickets (job_no,status,updated_at) VALUES ('CAPJ$i','FOR_BILLING',NOW())");
        mysqli_query($conn, "INSERT INTO billing_tickets (ticket_no,sender_branch,receiver,status,updated_at) VALUES ('CAPB$i','OMOA','BILLING','PENDING',NOW())");
    }
    [$it, $cnt, $all] = $chg('actas', '?modules=CHARGES');
    ok($all >= 120 && count($it) >= 1, "D7 CAP: charge-submitted items survive 120 cut (list $all, charge items " . count($it) . ", actionable $cnt)");

    /* D9: live DB without the V2_982 columns (ar_no first, then billing_reason): Billing bell must still list the SUBMITTED charges (module CHARGES) */
    $bad = function ($b) { return (bool)preg_match('#(Warning|Fatal error|Notice|Uncaught)\b#', $b); };
    [$pc0, $pb0] = $req('billing', 'charges_monitoring.php?view=billing&type=ALL'); $pageOk0 = $pc0 === 200 && !$bad($pb0);
    $qi = mysqli_query($conn, "SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema='$db' AND table_name='audit_charge_monitoring' AND column_name IN ('ar_company','ar_no','ar_path','ar_name','billing_reason') AND index_name<>'PRIMARY'");
    while ($qi && $ix = mysqli_fetch_row($qi)) mysqli_query($conn, "ALTER TABLE audit_charge_monitoring DROP INDEX `{$ix[0]}`");
    $subIds = []; $qs = mysqli_query($conn, "SELECT record_no FROM audit_charge_monitoring WHERE category<>'EMPLOYEE' AND billing_status='SUBMITTED'");
    while ($qs && $r = mysqli_fetch_row($qs)) $subIds[] = $r[0];
    foreach ([['ar_no'], ['billing_reason']] as $step => $cols) {
        $dr = true; foreach ($cols as $cn) { $e = mysqli_query($conn, "SHOW COLUMNS FROM audit_charge_monitoring LIKE '$cn'"); if ($e && mysqli_num_rows($e)) $dr = mysqli_query($conn, "ALTER TABLE audit_charge_monitoring DROP COLUMN `$cn`") && $dr; }
        [$it] = $chg('billing', '?modules=CHARGES');
        $recs = implode(' ', array_column($it, 'title')) . json_encode($it);
        $allIn = $subIds !== []; foreach ($subIds as $rn) $allIn = $allIn && strpos($recs, $rn) !== false;
        ok($dr && count($it) >= count($subIds) && $allIn && !array_diff(array_column($it, 'module'), ['CHARGES']), 'D9.' . ($step + 1) . ' without ' . implode('/', $cols) . ': Billing bell keeps all ' . count($subIds) . ' CHARGE_SUBMITTED items, module CHARGES (items ' . count($it) . ')');
    }
    [$pc1, $pb1] = $req('billing', 'charges_monitoring.php?view=billing&type=ALL');
    if ($pageOk0) ok($pc1 === 200 && !$bad($pb1), "D9.3 Billing Review page still 200 without PHP warnings (HTTP $pc1)");
    else echo "INFO D9.3: Billing page not clean even before the drop (HTTP $pc0), skipped\n";
    if ($pageOk0 && ($pc1 !== 200 || $bad($pb1))) echo "  (D9.3 detail: HTTP $pc1 " . (preg_match('#(Warning|Fatal error|Notice|Uncaught)[^<]{0,200}#', $pb1, $mm) ? $mm[0] : '') . ")\n";
} catch (Throwable $e) {
    $fail++; echo 'FAIL: exception ' . $e->getMessage() . ' @' . $e->getLine() . "\n";
} finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    foreach (array_diff(glob($arDir . '/*/*/*.docx') ?: [], $arBefore) as $f) @unlink($f);
    foreach (glob($arDir . '/*/*', GLOB_ONLYDIR) ?: [] as $d) @rmdir($d);
    foreach (glob($arDir . '/*', GLOB_ONLYDIR) ?: [] as $d) @rmdir($d);
    foreach (glob(sys_get_temp_dir() . '/sess_chkhttp*') ?: [] as $f) @unlink($f);
    ok(count(glob($arDir . '/*/*/*.docx') ?: []) === count($arBefore), 'cleanup: no AR file left behind');
    @mysqli_close($conn ?? null);
    exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
}
echo ($fail ? 'FAILED' : 'PASSED') . " ($pass passed, $fail failed)\n";
exit($fail ? 1 : 0);
