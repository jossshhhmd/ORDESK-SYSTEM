<?php
/* V2.1048 LGT + LOG New Request revision check (helper level, both twins). CLI only.
   Own fixture DB ordesk_chk_rev_<random> (schema clone, read-only dump), dropped in finally. The real DB is never written. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$pass = 0; $fail = 0; $created = false;
function ok($c, $l, $d = '') { global $fail, $pass; if ($c) { $pass++; echo "PASS  $l\n"; } else { $fail++; echo "FAIL  $l" . ($d !== '' ? "  [$d]" : '') . "\n"; } }
function rej(callable $fn) { try { $fn(); return null; } catch (InvalidArgumentException $e) { return $e->getMessage(); } catch (Throwable $e) { return 'OTHER:' . $e->getMessage(); } }
$db = 'ordesk_chk_rev_' . bin2hex(random_bytes(4));
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    foreach (['V2_1047_log_approvals', 'V2_1048_lgt_log_request_revision', 'V2_1070_budget_currency', 'V2_1072_payment_from'] as $mig) {
        mysqli_multi_query($conn, file_get_contents($root . "/migrations/$mig.sql"));
        while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    }
    foreach (['ceo_approval_seq', 'log_approval_seq'] as $sq) mysqli_query($conn, "INSERT INTO $sq (id,last_no) VALUES (1,0)");
    $GLOBALS['conn'] = $conn;
    define('ORDESK_LOG_APPROVER_EMAILS', ['log@check.test']);
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/ceo_approvals.php';
    require_once $root . '/helpers/log_approvals.php';

    foreach (['ca' => ['ceo_approvals', 'ceo_approval_involved'], 'loa' => ['log_approvals', 'log_approval_involved']] as $p => [$T, $TI]) {
        $f = fn($n) => $p . '_' . $n;
        $mis = ['user_id' => 40, 'name' => 'Mis User', 'email' => 'u40@chk.test', 'department' => 'MIS', 'group' => 'MANPOWER PLANNING', 'branch' => '', 'can_request' => true, 'is_ceo' => false, 'is_approver' => false, 'is_admin' => false, 'role' => 'STAFF', 'raw_role' => 'STAFF'];
        $base = ['description' => 'Test', 'request_type' => 'PO_APPROVAL', 'payee' => 'Acme', 'date_needed' => date('Y-m-d', strtotime('+3 days')), 'involved_1' => ['MIS'], 'involved_2' => ['ACCOUNTING'], 'company' => "OCAMPO'S VENTURES, INC.", 'request_priority' => 'URGENT'];
        echo "--- $p ---\n";
        $c = $f('clean_input')(array_merge($base, ['involved_1' => ['RETAIL|SM MEGAMALL', 'RETAIL|OFAR'], 'involved_2' => ['ACCOUNTING', 'CASH MANAGEMENT', 'BILLING'], 'rcv_primary' => 'CASH MANAGEMENT']));
        ok(count($c['req_rows']) === 2 && $c['req_rows'][0] === ['RETAIL', 'SM MEGAMALL'], "$p: retail branches parsed");
        ok($c['receivers'][0] === 'CASH MANAGEMENT' && count($c['receivers']) === 3, "$p: chosen primary goes first");
        $c2 = $f('clean_input')(array_merge($base, ['involved_2' => ['ACCOUNTING', 'BILLING'], 'rcv_primary' => 'NOPE']));
        ok($c2['receivers'][0] === 'ACCOUNTING', "$p: bad primary falls back to first pick");
        ok(strpos((string)rej(fn() => $f('clean_input')(array_merge($base, ['involved_1' => ['RETAIL|NOT A BRANCH']]))), 'valid branch') !== false, "$p: unknown branch rejected");
        // V2.1072 optional Payment from (free text)
        ok($f('clean_input')($base)['payment_from'] === '' && $f('clean_input')(array_merge($base, ['payment_from' => '  LOG - Sir K  ']))['payment_from'] === 'LOG - Sir K', "$p: payment_from optional + trimmed");
        ok(rej(fn() => $f('clean_input')(array_merge($base, ['payment_from' => 'x']))) !== null && rej(fn() => $f('clean_input')(array_merge($base, ['payment_from' => str_repeat('a', 121)]))) !== null, "$p: payment_from length 2-120");
        $pfId = $f('create')($conn, $mis, array_merge($base, ['payment_from' => 'LOG']), null); $pfRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT payee, payment_from FROM $T WHERE id=" . (int)$pfId));
        ok($f('has_payfrom')($conn) && ($pfRow['payment_from'] ?? '') === 'LOG' && $pfRow['payee'] === 'Acme', "$p: payment_from saved with the request", json_encode($pfRow));
        ok(strpos((string)rej(fn() => $f('clean_input')(array_merge($base, ['involved_1' => ['MIS|SM MEGAMALL']]))), 'valid branch') !== false, "$p: branch on a non-retail section rejected");
        ok(strpos((string)rej(fn() => $f('clean_input')(array_merge($base, ['involved_1' => ['ACCOUNTING']]), $mis)), 'valid requesting') !== false, "$p: requester cannot send as another group");
        ok(rej(fn() => $f('clean_input')(array_merge($base, ['involved_1' => ['MANPOWER PLANNING', 'AUDIT']]), $mis)) === null, "$p: own group head + section allowed");
        ok(strpos((string)rej(fn() => $f('clean_input')(array_merge($base, ['request_priority' => 'LOW']))), 'Normal, High or Urgent') !== false, "$p: Low priority rejected");
        ok(strpos((string)rej(fn() => $f('clean_input')(array_merge($base, ['company' => 'NOT A COMPANY']))), 'valid company') !== false, "$p: unknown company rejected");
        $co = $f('clean_input')(array_merge($base, ['company' => 'OTHERS', 'company_other' => 'Acme Corp']));
        ok($co['company'] === 'Acme Corp', "$p: Others company typed");
        $multi = $f('clean_input')(array_merge($base, ['company' => ['ALMANDITE VENTURES INC', 'OTHERS', 'ALMANDITE VENTURES INC'], 'company_other' => 'Acme Corp']));
        ok($multi['company'] === 'ALMANDITE VENTURES INC | Acme Corp', "$p: several companies joined, duplicates dropped");
        ok(strpos((string)rej(fn() => $f('clean_input')(array_merge($base, ['company' => ['ALMANDITE VENTURES INC', 'NOT A COMPANY']]))), 'valid company') !== false, "$p: one bad company in the list rejected");
        $legacy = $f('clean_input')(['description' => 'Pay', 'request_type' => 'OTHER', 'request_type_other' => 'Payment request', 'date_needed' => date('Y-m-d'), 'involved_1' => 'CASH MANAGEMENT', 'involved_2' => ['ACCOUNTING']]);
        ok($legacy['company'] === '' && $legacy['request_priority'] === '', "$p: payment link input (no company/priority) still cleans");
        $req = $f('require_form_fields');
        ok(strpos((string)rej(fn() => $req($legacy, true)), 'request type') !== false, "$p: OTHER not offered by the form");
        ok(strpos((string)rej(fn() => $req(array_merge($c, ['company' => '']), true)), 'company') !== false, "$p: company required");
        ok(strpos((string)rej(fn() => $req(array_merge($c, ['request_priority' => '']), true)), 'priority') !== false, "$p: priority required");
        ok(strpos((string)rej(fn() => $req($c, false)), 'Attach') !== false, "$p: attachment required");
        ok(rej(fn() => $req($c, true)) === null, "$p: complete form passes");
        foreach (['MGMT_DOCUMENTATION', 'MGMT_ADMINISTRATIVE', 'MGMT_SYSTEM_ACCESS', 'EVENT', 'FLIGHT_TICKET'] as $t) ok(rej(fn() => $req(array_merge($c, ['request_type' => $t]), true)) === null, "$p: type $t offered");
        if ($p === 'loa') { // John 2026-12-17: Inventory Management + sections get their own types; everyone else (and LGT) unchanged
            foreach (['INVENTORY MANAGEMENT', 'SW STOCK MANAGEMENT'] as $d) { $g = loa_request_type_groups($d); ok(!in_array('FLIGHT_TICKET', $g['EXPENSES'][1], true) && in_array('SUPPLIER_PAYMENT', $g['EXPENSES'][1], true) && in_array('FORWARDER_PAYMENT', $g['EXPENSES'][1], true) && in_array('MGMT_PRICING', $g['MANAGEMENT'][1], true), "loa: $d types"); }
            $g = loa_request_type_groups('ACCOUNTING'); ok(in_array('FLIGHT_TICKET', $g['EXPENSES'][1], true) && !in_array('SUPPLIER_PAYMENT', $g['EXPENSES'][1], true) && !in_array('MGMT_PRICING', $g['MANAGEMENT'][1], true), 'loa: other departments unchanged');
            ok(strpos((string)rej(fn() => loa_require_form_fields(['request_type' => 'FLIGHT_TICKET', 'company' => 'X', 'request_priority' => 'NORMAL'], true, 'INVENTORY MANAGEMENT')), 'request type') !== false, 'loa: Inventory cannot post Flight Booking');
            ok(rej(fn() => loa_require_form_fields(['request_type' => 'MGMT_PRICING', 'company' => 'X', 'request_priority' => 'NORMAL'], true, 'INVENTORY MANAGEMENT')) === null, 'loa: Inventory can post Pricing');
        }
        ok(array_keys($f('priority_choices')()) === ['NORMAL', 'HIGH', 'URGENT'], "$p: priority choices have no Low");
        ok($f('sla_hours')() === ['NORMAL' => 72, 'HIGH' => 48, 'URGENT' => 12], "$p: SLA hours 72/48/12");
        ok($f('sla_due')(['request_priority' => 'URGENT', 'created_at' => '2026-12-16 08:00:00']) === '2026-12-16 20:00:00', "$p: urgent due in 12h");
        ok($f('type_label')(['request_type' => 'FLIGHT_TICKET']) === 'Flight Booking' && $f('type_label')(['request_type' => 'ALLOWANCE']) === 'Allowance', "$p: type labels (new + legacy)");
        $groups = $f('picker_groups')();
        ok(($groups['INVENTORY MANAGEMENT'] ?? []) === ['STOCK MANAGEMENT', 'SW STOCK MANAGEMENT', 'PRODUCTION', 'PRODUCTION SW'], "$p: Inventory Management receivers");
        ok(!in_array('FINANCE MANAGER', array_merge(...array_values($groups)), true), "$p: no manager heads in receiving");

        $up = ['error' => UPLOAD_ERR_OK]; $v = $f('validate_form');
        ok(rej(fn() => $v($base, $mis, $up)) === null, "$p: validate_form passes a complete post");
        ok(strpos((string)rej(fn() => $v($base, $mis, null)), 'Attach') !== false && rej(fn() => $v($base, $mis, null, true)) === null, "$p: validate_form needs a file unless one is kept");
        ok(strpos((string)rej(fn() => $v(array_merge($base, ['involved_1' => ['ACCOUNTING']]), $mis, $up)), 'valid requesting') !== false, "$p: validate_form enforces own group");
        // store: two requesters (one branch), primary + secondary receivers
        $a = $mis; $a['department'] = 'RETAIL'; $a['group'] = 'RETAIL';
        $id = $f('tx')($conn, function () use ($conn, $a, $c, $f) { return $f('insert_request')($conn, $a, $c, null); });
        $row = $f('get')($conn, $id);
        $recv = $f('receivers')($row);
        ok($row['company'] === "OCAMPO'S VENTURES, INC." && $row['request_priority'] === 'URGENT', "$p: company + requested priority stored");
        ok(array_column($recv, 'status') === ['OPEN', 'VIEW', 'VIEW'] && $recv[0]['department'] === 'CASH MANAGEMENT', "$p: primary OPEN, secondaries VIEW");
        $rq = $f('requesters')($row);
        ok(count($rq) === 1 && $rq[0]['branch'] === 'SM MEGAMALL | OFAR', "$p: requesting branch stored", json_encode($rq));
        ok(!$f('completed')($row), "$p: not complete while primary open");
        mysqli_query($conn, "UPDATE $T SET status='APPROVED' WHERE id=$id");
        mysqli_query($conn, "UPDATE $TI SET status='DONE' WHERE approval_id=$id AND department='CASH MANAGEMENT'");
        $row = $f('get')($conn, $id);
        ok($f('completed')($row), "$p: complete once the primary is done (secondaries do not block)");
        $cash = ['department' => 'CASH MANAGEMENT', 'user_id' => 10, 'is_admin' => false]; $acc = ['department' => 'ACCOUNTING', 'user_id' => 2, 'is_admin' => false];
        mysqli_query($conn, "UPDATE $TI SET status='OPEN' WHERE approval_id=$id AND department='CASH MANAGEMENT'");
        $row = $f('get')($conn, $id);
        ok(!$f('can_act')($row, $acc) && $f('can_act')($row, $cash), "$p: secondary cannot act, primary can");
        ok($f('can_view')($row, $acc + ['is_ceo' => false, 'is_approver' => false]), "$p: secondary can view an approved request");
        ok($f('can_revise')($row), "$p: revise allowed while only OPEN/VIEW rows");
        ok(!$f('acc_can')($row, $acc), "$p: Accounting as secondary has no Accounting actions");
        $a2 = $mis; $a2['department'] = 'MIS';
        $id2 = $f('tx')($conn, function () use ($conn, $a2, $f, $base) { return $f('insert_request')($conn, $a2, $f('clean_input')(array_merge($base, ['budget_amount' => '500', 'has_budget' => 1, 'involved_2' => ['ACCOUNTING', 'CASH MANAGEMENT']])), null); });
        $r2 = $f('get')($conn, $id2);
        // V2.1070 budget currency
        $bud = fn($amt, $cur = null) => $f('clean_input')(array_merge($base, ['has_budget' => 1, 'budget_amount' => $amt, 'involved_2' => ['ACCOUNTING']] + ($cur === null ? [] : ['budget_currency' => $cur])));
        $u = $bud('$ 32,503.28');
        ok($u['budget_amount'] === '32503.28' && $u['budget_currency'] === 'USD', "$p: typed \"$ 32,503.28\" with no dropdown = USD 32503.28");
        ok($bud('USD 500', 'EUR')['budget_currency'] === 'EUR' && $bud('500')['budget_currency'] === 'PHP', "$p: dropdown wins; default PHP");
        ok($bud("\u{20AC}1,000.5", 'EUR')['budget_amount'] === '1000.50' && $bud('500 JPY', 'JPY')['budget_amount'] === '500.00', "$p: symbols and trailing codes stripped");
        ok(rej(fn() => $bud('500', 'XXX')) === 'Choose a valid currency.', "$p: unknown currency rejected");
        foreach (['-5', 'abc', '0', '12.345'] as $bad) ok(strpos((string)rej(fn() => $bud($bad, 'USD')), 'Enter the budget amount') === 0, "$p: bad amount \"$bad\" rejected");
        $idU = $f('tx')($conn, function () use ($conn, $a2, $f, $u) { return $f('insert_request')($conn, $a2, $u, null); });
        $rU = $f('get')($conn, $idU);
        ok($rU['budget_currency'] === 'USD' && $f('money')($rU['budget_amount'], $rU['budget_currency']) === '$32,503.28', "$p: USD saved and shown as $32,503.28");
        ok($f('sums_label')($f('sums')([$rU, ['budget_amount' => '100', 'budget_currency' => 'PHP'], ['budget_amount' => '200'], ['budget_amount' => null]])) === "$32,503.28 · \u{20B1}300.00", "$p: totals kept per currency, never mixed");
        ok($f('acc_can')($r2, $acc), "$p: Accounting as primary keeps its actions");
        // old rows (no company / priority) stay readable
        mysqli_query($conn, "UPDATE $T SET company=NULL, request_priority=NULL WHERE id=$id2");
        $r3 = $f('get')($conn, $id2);
        ok($f('sla_due')($r3) === '', "$p: old row has no respond-by");
        if ($p === 'ca') ok(ceaf_title('STOCK MANAGEMENT') === 'Ocampos Stock Management' && ceaf_title('CASH MANAGEMENT') === 'Treasury' && ceaf_title('PRODUCTION') === 'Production Ocampos', "ca: display names");
    }
} catch (Throwable $e) { $fail++; echo "FAIL  exception: " . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; }
finally { if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE `$db`\""); }
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
