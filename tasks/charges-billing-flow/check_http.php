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
    $m = $mirror($rA['id']); ok($m && $m['billing_status'] === 'PENDING_LINK' && $m['submitter_section'] === 'ACCOUNTING', 'A7 linked Employee Charge is held (not counted) while Billing reviews');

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
    foreach ([$rA, $rB, $rC] as $r) $req('billing', 'charges_monitoring.php', ['action' => 'billing_approve', 'record_id' => $r['id']] + $in);
    $a = $row("id=" . (int)$rA['id']); $b = $row("id=" . (int)$rB['id']); $c = $row("id=" . (int)$rC['id']);
    ok($a['billing_status'] === 'APPROVED' && $b['billing_status'] === 'APPROVED' && $c['billing_status'] === 'APPROVED' && $a['status'] === 'POSTED' && $a['ar_no'] && $b['ar_no'] && $c['ar_no'] && $a['ar_no'] !== $b['ar_no'], 'B1 Billing approve over HTTP -> POSTED with distinct AR numbers');
    $m = $mirror($a['id']); ok($m && $m['billing_status'] === 'APPROVED' && $m['status'] === 'POSTED', 'B1b linked Employee Charge becomes Approved + Posted with the financial charge');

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
    ok($er && strpos($tr($rec, $er['record_no']), 'For Receiving') === false && preg_match('#class="pill [^"]*">Draft</span>#', $edr) && strpos($edr, 'For Receiving') === false, 'D3b EMPLOYEE bulk row: Records list never "For Receiving" (list Status column = employee status by design); drawer shows Draft');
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
