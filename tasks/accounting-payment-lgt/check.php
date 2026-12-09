<?php
/* V2.1007 Accounting payment -> LGT check (PLAN T8). CLI only. Fixture DBs ordesk_chk_lgt_*_<random> are created and dropped here;
   the real DB is never opened. No files are written (no uploads). */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$H = getenv('ORDESK_DB_HOST') ?: 'localhost';
$U = getenv('ORDESK_DB_USER') ?: 'root';
$P = getenv('ORDESK_DB_PASS') ?: '';
$PORT = (int)(getenv('ORDESK_DB_PORT') ?: 3306);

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
    $_SESSION = ['user_id' => $u['id'], 'email' => $u['email'], 'full_name' => $u['name'], 'role' => $u['role'], 'department' => $u['dept'], 'branch' => ''];
    unset($GLOBALS['ordesk_module_access_cache']);
    return ap_actor();
}
function mkdb($admin, $db, $H, $U, $P, $PORT, $root, array $migs, array $users) {
    mysqli_query($admin, "CREATE DATABASE `$db` CHARACTER SET utf8mb4");
    $c = mysqli_connect($H, $U, $P, $db, $PORT);
    foreach ($migs as $m) {
        mysqli_multi_query($c, file_get_contents("$root/migrations/$m"));
        while (mysqli_more_results($c) && mysqli_next_result($c)) { }
    }
    mysqli_query($c, "CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE', sc_tag VARCHAR(40) NULL)");
    foreach ($users as $u) mysqli_query($c, sprintf("INSERT INTO users (id,full_name,email,department,role) VALUES (%d,'%s','%s','%s','%s')", $u['id'], $u['name'], $u['email'], $u['dept'], $u['role']));
    return $c;
}
function tk($conn, $no, $amount, $status, $createdBy, $dept = 'STOCK MANAGEMENT') {
    $a = mysqli_real_escape_string($conn, $amount);
    mysqli_query($conn, "INSERT INTO acc_payment_tickets (ticket_no,status,payee,amount,purpose,due_date,cost_ref,department,created_by,created_by_email,requested_by_name) VALUES ('$no','$status','Acme Supplies','$a','Display cases',NULL,'CC-1','$dept',$createdBy,'u$createdBy@chk.test','User $createdBy')");
    return (int)mysqli_insert_id($conn);
}
function cnt($conn, $sql) { return (int)ap_rows($conn, $sql)[0]['c']; }

$M = ['V2_949_accounting_payment_tickets.sql', 'V2_970_ceo_approvals.sql', 'V2_979_ceo_budget_amount.sql', 'V2_1005_ceo_request_type.sql', 'V2_1017_lgt_treasury.sql', 'V2_1018_lgt_direct_treasury.sql'];
$sfx = bin2hex(random_bytes(4));
$db1 = "ordesk_chk_lgt_a_$sfx"; $db2 = "ordesk_chk_lgt_b_$sfx";
$admin = mysqli_connect($H, $U, $P, '', $PORT);
if (!$admin) exit("FAIL  cannot connect to MySQL\n");
$created = [];

try {
    $mk = function ($id, $role, $dept) { return ['id' => $id, 'email' => "u$id@chk.test", 'name' => "User $id", 'role' => $role, 'dept' => $dept]; };
    $sc = $mk(1, 'STOCK_CONTROL', 'STOCK MANAGEMENT'); $accStaff = $mk(2, 'STAFF', 'ACCOUNTING'); $accTc = $mk(3, 'TC', 'ACCOUNTING');
    $ceo = $mk(4, 'CEO', ''); $sysAdmin = $mk(5, 'ADMIN', 'MIS'); $mis = $mk(6, 'STAFF', 'MIS');
    $reqStaff = $mk(7, 'STAFF', 'STOCK MANAGEMENT'); $reqOther = $mk(8, 'STAFF', 'STOCK MANAGEMENT'); $accMgr = $mk(9, 'MANAGER', 'ACCOUNTING');
    $cash = $mk(10, 'STAFF', 'CASH MANAGEMENT');
    $users = [$sc, $accStaff, $accTc, $ceo, $sysAdmin, $mis, $reqStaff, $reqOther, $accMgr, $cash];
    $created[] = $db1;
    $conn = mkdb($admin, $db1, $H, $U, $P, $PORT, $root, array_merge($M, ['V2_1007_accounting_payment_lgt.sql']), $users);
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/security.php';
    require_once $root . '/helpers/accounting_payments.php';
    require_once $root . '/helpers/ceo_approvals.php';
    require_once $root . '/helpers/live_notifications.php';
    $GLOBALS['conn'] = $conn;
    t('fixture A has ceo_approval_id (ap_lgt_ready), all CEO tables (ca_ready), V2.1017 payee + releases', ap_lgt_ready($conn) && ca_ready($conn) && ca_has_payee($conn) && ap_releases_ready($conn));
    $form = ['payee' => 'Acme Supplies', 'amount' => '20,000', 'purpose' => 'Display cases', 'due_date' => '', 'cost_ref' => 'CC-100', 'doc_type' => 'INVOICE'];
    $ceoForm = ['description' => 'Approve the new server purchase.', 'request_type' => 'PO_APPROVAL', 'payee' => 'Dell Philippines', 'date_needed' => date('Y-m-d', strtotime('+3 days')), 'involved_1' => 'ADMIN OFFICE', 'involved_2' => ['BILLING']];
    $bells = function ($u, $kind, $module, $rid) use ($conn) {
        actor($u);
        $feed = ordesk_collect_live_notifications($conn, 200);
        return count(array_filter($feed['items'], fn($i) => $i['module'] === $module && $i['kind'] === $kind && (int)$i['record_id'] === (int)$rid));
    };

    echo "== Scenario A: above limit via LGT ==\n";
    $id1 = tk($conn, 'ACC-T-0001', '50000.00', 'IN_REVIEW', $sc['id']);
    $m = rejected(fn() => ap_transition($conn, actor($accTc), $id1, 'APPROVE'));
    t('A TC APPROVE at 50,000.00 rejected "needs LGT approval first"', $m === 'This request needs LGT approval first.', (string)$m);
    $lgt = null;
    $m = rejected(function () use (&$lgt, $conn, $accTc, $id1) { $lgt = ap_send_lgt($conn, actor($accTc), $id1); });
    t('A TC SEND_LGT returns LGT-00N', $m === null && preg_match('/^LGT-\d{3}$/', (string)$lgt) === 1, (string)$m . ' ' . $lgt);
    $T = ap_get($conn, $id1); $caId = (int)$T['ceo_approval_id']; $ca = ca_get($conn, $caId);
    t('A exactly one ceo row, PENDING', cnt($conn, 'SELECT COUNT(*) c FROM ceo_approvals') === 1 && $ca && $ca['status'] === 'PENDING');
    t('A ca row budget 50000.00, OTHER / "Payment request"', $ca && $ca['budget_amount'] === '50000.00' && $ca['request_type'] === 'OTHER' && $ca['request_type_other'] === 'Payment request', json_encode($ca));
    t('A ca row dept ACCOUNTING group FINANCE', $ca && $ca['requester_department'] === 'ACCOUNTING' && $ca['requester_group'] === 'FINANCE', $ca ? "{$ca['requester_department']}/{$ca['requester_group']}" : '');
    $inv = $ca ? array_column($ca['involved'], 'department') : [];
    t('A requesting = ticket dept, receiver = ACCOUNTING (John 2026-12-09)', $inv === ['STOCK MANAGEMENT', 'ACCOUNTING'] && array_column(ca_receivers($ca), 'department') === ['ACCOUNTING'], json_encode($inv));
    t('A LGT row carries payee + Date Needed = today (no due date)', $ca && $ca['payee'] === 'Acme Supplies' && $ca['date_needed'] === date('Y-m-d'), $ca ? "{$ca['payee']}/{$ca['date_needed']}" : '');
    t('A ticket FOR_LGT and linked', $T['status'] === 'FOR_LGT' && $caId > 0);
    t('A V2.1018: payment-linked LGT with budget + ACCOUNTING receiver never enters treasury mode', ap_releases_ca_ready($conn) && (float)$ca['budget_amount'] > 0 && ca_treasury_mode($conn, $ca) === false);
    t('A logs both sides (SEND_LGT on ticket, CREATE on ca)', cnt($conn, "SELECT COUNT(*) c FROM acc_payment_ticket_logs WHERE ticket_id=$id1 AND action='SEND_LGT'") === 1 && cnt($conn, "SELECT COUNT(*) c FROM ceo_approval_logs WHERE approval_id=$caId AND action='CREATE'") === 1);
    $m = rejected(fn() => ap_transition($conn, actor($accTc), $id1, 'CANCEL'));
    t('A CANCEL on FOR_LGT blocked', $m === 'This request cannot be changed from its current status.' && ap_get($conn, $id1)['status'] === 'FOR_LGT', (string)$m);
    actor($ceo);
    $m = rejected(fn() => ca_decide($conn, ca_actor(), $caId, 'RETURN', 'send back please'));
    t('A ca RETURN on linked row rejected', $m === 'Use Approve or Decline for payment requests.', (string)$m);
    actor($accTc);
    $m = rejected(fn() => ca_cancel($conn, ca_actor(), $caId));
    t('A ca_cancel on linked row rejected', $m === 'This LGT request belongs to a payment request and cannot be cancelled here.', (string)$m);
    actor($ceo);
    $m = rejected(fn() => ca_decide($conn, ca_actor(), $caId, 'APPROVE', '', 'HIGH'));
    t('A LGT APPROVE succeeds (priority HIGH)', $m === null && ca_get($conn, $caId)['priority'] === 'HIGH', (string)$m);
    t('A ticket APPROVED', ap_get($conn, $id1)['status'] === 'APPROVED');
    t('A involved rows all DONE', cnt($conn, "SELECT COUNT(*) c FROM ceo_approval_involved WHERE approval_id=$caId AND status='OPEN'") === 0 && cnt($conn, "SELECT COUNT(*) c FROM ceo_approval_involved WHERE approval_id=$caId AND status='DONE'") === 2);
    actor($accStaff);
    $open = array_filter(ca_to_act($conn, ca_actor()), fn($r) => in_array('OPEN', array_column($r['involved'], 'status'), true));
    t('A TO_ACT ACCOUNTING has no OPEN rows (0)', count($open) === 0, (string)count($open));
    t('A exactly one ACC_LGT_APPROVED bell for Accounting', $bells($accStaff, 'ACC_LGT_APPROVED', 'ACCOUNTING', $id1) === 1);
    t('A no CEO_UPDATE bell for the linked row (Accounting and requester dept)', $bells($accStaff, 'CEO_UPDATE', 'CEO_APPROVALS', $caId) === 0 && $bells($sc, 'CEO_UPDATE', 'CEO_APPROVALS', $caId) === 0);
    t('A MARK_PAID removed (Unknown action)', rejected(fn() => ap_transition($conn, actor($accStaff), $id1, 'MARK_PAID')) === 'Unknown action.');
    $m = rejected(fn() => ap_add_release($conn, actor($accStaff), $id1, '50,000'));
    t('A Accounting sends one 50,000 release -> FOR_TREASURY', $m === null && ap_get($conn, $id1)['status'] === 'FOR_TREASURY', (string)$m);
    t('A Cash Management gets ACC_TREASURY bell and can view the other-dept ticket', $bells($cash, 'ACC_TREASURY', 'ACCOUNTING', $id1) === 1 && ap_can_view(ap_get($conn, $id1), actor($cash)));
    $rid = (int)(ap_releases($conn, $id1)[0]['id'] ?? 0); $res = null;
    $m = rejected(function () use (&$res, $conn, $cash, $rid) { $res = ap_release_paid($conn, actor($cash), $rid, 'NS-1'); });
    t('A Cash Management pays it -> PAID (Complete), netsuite_ref = control no.', $m === null && $res === 'PAID' && ap_get($conn, $id1)['status'] === 'PAID' && ap_get($conn, $id1)['netsuite_ref'] === 'NS-1', (string)$m . $res);

    echo "== Scenario B: decline and resend ==\n";
    $id2 = tk($conn, 'ACC-T-0002', '20000.00', 'IN_REVIEW', $sc['id']);
    $m = rejected(fn() => ap_send_lgt($conn, actor($accStaff), $id2));
    t('B STAFF SEND_LGT below limit (manual) allowed', $m === null && ap_get($conn, $id2)['status'] === 'FOR_LGT', (string)$m);
    $ca2 = (int)ap_get($conn, $id2)['ceo_approval_id'];
    actor($ceo);
    $m = rejected(fn() => ca_decide($conn, ca_actor(), $ca2, 'DECLINE', 'Need quotation'));
    $T = ap_get($conn, $id2);
    t('B DECLINE -> ticket RETURNED, last_remarks "LGT: Need quotation"', $m === null && $T['status'] === 'RETURNED' && $T['last_remarks'] === 'LGT: Need quotation', (string)$m . ' ' . json_encode($T));
    $m = rejected(fn() => ap_resubmit($conn, actor($sc), $id2, $form, null));
    t('B requester resubmits -> SUBMITTED', $m === null && ap_get($conn, $id2)['status'] === 'SUBMITTED', (string)$m);
    $m = rejected(fn() => ap_transition($conn, actor($accStaff), $id2, 'START_REVIEW'));
    t('B START_REVIEW -> IN_REVIEW', $m === null && ap_get($conn, $id2)['status'] === 'IN_REVIEW', (string)$m);
    $m = rejected(fn() => ap_send_lgt($conn, actor($accTc), $id2));
    $new = (int)ap_get($conn, $id2)['ceo_approval_id'];
    t('B SEND_LGT again = NEW ca id, old DECLINED row stays', $m === null && $new > 0 && $new !== $ca2 && ca_get($conn, $ca2)['status'] === 'DECLINED' && ca_get($conn, $new)['status'] === 'PENDING', (string)$m . " old=$ca2 new=$new");
    $id3 = tk($conn, 'ACC-T-0003', '1000.00', 'IN_REVIEW', $accStaff['id']);
    $m = rejected(fn() => ap_send_lgt($conn, actor($accStaff), $id3));
    t('B submitter cannot SEND_LGT own ticket', $m === 'You cannot process a request you submitted.' && ap_get($conn, $id3)['status'] === 'IN_REVIEW', (string)$m);
    $m = rejected(fn() => ap_send_lgt($conn, actor($sysAdmin), $id3));
    t('B Admin can SEND_LGT', $m === null && ap_get($conn, $id3)['status'] === 'FOR_LGT', (string)$m);
    $id4 = tk($conn, 'ACC-T-0004', '49999.99', 'IN_REVIEW', $sc['id']);
    $m = rejected(fn() => ap_transition($conn, actor($accStaff), $id4, 'APPROVE'));
    t('B 49,999.99 STAFF approve rejected', $m === 'Only the Accounting TC or manager can approve.', (string)$m);
    $m = rejected(fn() => ap_transition($conn, actor($accTc), $id4, 'APPROVE'));
    t('B 49,999.99 TC approves', $m === null && ap_get($conn, $id4)['status'] === 'APPROVED', (string)$m);
    $id5 = tk($conn, 'ACC-T-0005', '60000.00', 'IN_REVIEW', $sc['id']);
    $nCa = cnt($conn, 'SELECT COUNT(*) c FROM ceo_approvals'); $seq = cnt($conn, 'SELECT last_no c FROM ceo_approval_seq WHERE id=1');
    mysqli_query($conn, 'DELETE FROM ceo_approval_seq');
    $m = rejected(fn() => ap_send_lgt($conn, actor($accTc), $id5));
    mysqli_query($conn, "INSERT INTO ceo_approval_seq (id,last_no) VALUES (1,$seq)");
    $T = ap_get($conn, $id5);
    t('B forced failure rolls back both tables', $m !== null && $T['status'] === 'IN_REVIEW' && $T['ceo_approval_id'] === null && cnt($conn, 'SELECT COUNT(*) c FROM ceo_approvals') === $nCa && cnt($conn, "SELECT COUNT(*) c FROM acc_payment_ticket_logs WHERE ticket_id=$id5 AND action='SEND_LGT'") === 0, (string)$m);

    echo "== Scenario D: deep gaps (V2.1007 deep test) ==\n";
    $dHigh = tk($conn, 'ACC-T-0101', '50000.00', 'IN_REVIEW', $reqStaff['id']);
    $dLow = tk($conn, 'ACC-T-0102', '1000.00', 'IN_REVIEW', $reqStaff['id']);
    foreach ([['stock-control (same dept)', $sc], ['requester STAFF (creator)', $reqStaff], ['other STAFF same dept', $reqOther]] as [$lbl, $u]) {
        foreach ([['above', $dHigh], ['below', $dLow]] as [$lim, $tid]) {
            $m = rejected(fn() => ap_send_lgt($conn, actor($u), $tid));
            t("D $lbl SEND_LGT $lim limit refused", $m === 'Only Accounting can do this.' && ap_get($conn, $tid)['status'] === 'IN_REVIEW' && ap_get($conn, $tid)['ceo_approval_id'] === null, (string)$m);
        }
    }
    $m = rejected(fn() => ap_send_lgt($conn, actor($mis), $dHigh));
    t('D other-department user cannot even see the ticket for SEND_LGT', $m === 'Payment request not found.' || $m === 'Only Accounting can do this.', (string)$m);
    $b1 = tk($conn, 'ACC-T-0103', '49999.99', 'IN_REVIEW', $reqStaff['id']);
    $b2 = tk($conn, 'ACC-T-0104', '50000.00', 'IN_REVIEW', $reqStaff['id']);
    $b3 = tk($conn, 'ACC-T-0105', '50000.01', 'IN_REVIEW', $reqStaff['id']);
    t('D boundary 49,999.99 below limit, 50,000.00 and 50,000.01 need LGT', !ap_needs_lgt(ap_get($conn, $b1)) && ap_needs_lgt(ap_get($conn, $b2)) && ap_needs_lgt(ap_get($conn, $b3)));
    t('D 49,999.99 TC APPROVE via ap_transition', rejected(fn() => ap_transition($conn, actor($accTc), $b1, 'APPROVE')) === null && ap_get($conn, $b1)['status'] === 'APPROVED');
    foreach ([$b2, $b3] as $bid) {
        $m = rejected(fn() => ap_transition($conn, actor($accTc), $bid, 'APPROVE'));
        t("D TC APPROVE ticket $bid >= limit blocked", $m === 'This request needs LGT approval first.' && ap_get($conn, $bid)['status'] === 'IN_REVIEW', (string)$m);
        $m = rejected(fn() => ap_transition($conn, actor($accMgr), $bid, 'APPROVE'));
        t("D Manager APPROVE ticket $bid >= limit blocked", $m === 'This request needs LGT approval first.', (string)$m);
        $m = rejected(fn() => ap_transition($conn, actor($sysAdmin), $bid, 'APPROVE'));
        t("D Admin APPROVE ticket $bid >= limit blocked", $m === 'This request needs LGT approval first.' && ap_get($conn, $bid)['status'] === 'IN_REVIEW', (string)$m);
    }
    $nBefore = cnt($conn, 'SELECT COUNT(*) c FROM ceo_approvals');
    t('D bell TC ACC_APPROVE for IN_REVIEW ticket', $bells($accTc, 'ACC_APPROVE', 'ACCOUNTING', $b2) === 1);
    t('D bell Manager ACC_APPROVE for IN_REVIEW ticket', $bells($accMgr, 'ACC_APPROVE', 'ACCOUNTING', $b2) === 1);
    t('D bell CEO sees nothing for IN_REVIEW ticket', $bells($ceo, 'ACC_APPROVE', 'ACCOUNTING', $b2) === 0 && $bells($ceo, 'ACC_REVIEW', 'ACCOUNTING', $b2) === 0);
    t('D bell requester sees nothing for IN_REVIEW ticket', $bells($reqStaff, 'ACC_UPDATE', 'ACCOUNTING', $b2) === 0);
    $m = rejected(fn() => ap_send_lgt($conn, actor($accTc), $b2));
    $caB2 = (int)ap_get($conn, $b2)['ceo_approval_id'];
    t('D TC SEND_LGT at exactly 50,000.00', $m === null && $caB2 > 0 && ap_get($conn, $b2)['status'] === 'FOR_LGT', (string)$m);
    $m = rejected(fn() => ap_send_lgt($conn, actor($accTc), $b2));
    t('D double SEND_LGT second call rejected, no extra row', $m === 'This request cannot be changed from its current status.' && cnt($conn, 'SELECT COUNT(*) c FROM ceo_approvals') === $nBefore + 1 && (int)ap_get($conn, $b2)['ceo_approval_id'] === $caB2, (string)$m);
    $m = rejected(fn() => ap_transition($conn, actor($accMgr), $b2, 'APPROVE'));
    t('D APPROVE on FOR_LGT blocked', $m !== null && ap_get($conn, $b2)['status'] === 'FOR_LGT', (string)$m);
    $m = rejected(fn() => ap_transition($conn, actor($accMgr), $b2, 'RETURN', 'x'));
    t('D RETURN on FOR_LGT blocked', $m === 'This request cannot be changed from its current status.' && ap_get($conn, $b2)['status'] === 'FOR_LGT', (string)$m);
    t('D bell CEO CEO_PENDING for the linked row', $bells($ceo, 'CEO_PENDING', 'CEO_APPROVALS', $caB2) === 1);
    t('D bell TC/Manager no ACC_APPROVE while FOR_LGT', $bells($accTc, 'ACC_APPROVE', 'ACCOUNTING', $b2) === 0 && $bells($accMgr, 'ACC_APPROVE', 'ACCOUNTING', $b2) === 0);
    t('D bell requester no bell while FOR_LGT', $bells($reqStaff, 'ACC_UPDATE', 'ACCOUNTING', $b2) === 0 && $bells($reqStaff, 'CEO_UPDATE', 'CEO_APPROVALS', $caB2) === 0);
    $sum = ap_summary($conn, actor($accTc));
    t('D ap_summary has FOR_LGT count', isset($sum['FOR_LGT']) && $sum['FOR_LGT'] === cnt($conn, "SELECT COUNT(*) c FROM acc_payment_tickets WHERE status='FOR_LGT'"), json_encode($sum));
    t('D ap_list status=FOR_LGT filter returns FOR_LGT rows only', ($l = ap_list($conn, actor($accTc), ['status' => 'FOR_LGT'])) && count($l) === $sum['FOR_LGT'] && !array_diff(array_column($l, 'status'), ['FOR_LGT']));
    actor($ceo);
    $m = rejected(fn() => ca_decide($conn, ca_actor(), $caB2, 'DECLINE', 'Over budget'));
    t('D LGT DECLINE -> RETURNED "LGT: Over budget"', $m === null && ap_get($conn, $b2)['status'] === 'RETURNED' && ap_get($conn, $b2)['last_remarks'] === 'LGT: Over budget', (string)$m);
    t('D bell requester ACC_UPDATE (returned) once, no CEO_UPDATE duplicate', $bells($reqStaff, 'ACC_UPDATE', 'ACCOUNTING', $b2) === 1 && $bells($reqStaff, 'CEO_UPDATE', 'CEO_APPROVALS', $caB2) === 0);
    t('D bell Accounting no ACC_APPROVE for RETURNED', $bells($accTc, 'ACC_APPROVE', 'ACCOUNTING', $b2) === 0);
    $m = rejected(fn() => ap_resubmit($conn, actor($reqStaff), $b2, ['payee' => 'Acme Supplies', 'amount' => '55,000', 'purpose' => 'Display cases', 'due_date' => '', 'cost_ref' => 'CC-100', 'doc_type' => 'INVOICE'], null));
    t('D resubmit after LGT decline -> SUBMITTED, link kept until next send', $m === null && ap_get($conn, $b2)['status'] === 'SUBMITTED' && (int)ap_get($conn, $b2)['ceo_approval_id'] === $caB2, (string)$m);
    t('D old DECLINED link: re-decide no-ops (no ticket change)', ap_lgt_link($conn, $caB2) !== null && ap_get($conn, $b2)['status'] === 'SUBMITTED');
    $m = rejected(fn() => ap_send_lgt($conn, actor($accTc), $b2));
    t('D SEND_LGT while SUBMITTED refused', $m === 'This request cannot be changed from its current status.', (string)$m);
    rejected(fn() => ap_transition($conn, actor($accStaff), $b2, 'START_REVIEW'));
    $m = rejected(fn() => ap_send_lgt($conn, actor($accTc), $b2));
    $caNew = (int)ap_get($conn, $b2)['ceo_approval_id'];
    t('D second send creates NEW LGT row; old stays DECLINED; old id no longer links', $m === null && $caNew !== $caB2 && ca_get($conn, $caB2)['status'] === 'DECLINED' && ap_lgt_link($conn, $caB2) === null && (int)ap_lgt_link($conn, $caNew)['id'] === $b2, (string)$m);
    t('D new LGT row carries the resubmitted amount 55000.00', ca_get($conn, $caNew)['budget_amount'] === '55000.00', (string)ca_get($conn, $caNew)['budget_amount']);
    $leg = tk($conn, 'ACC-T-0106', '12000.00', 'SUBMITTED', $reqStaff['id']);
    mysqli_query($conn, "UPDATE acc_payment_tickets SET ceo_approval_id=NULL WHERE id=$leg");
    t('D legacy (NULL link) ap_get/ap_list/ap_lgt_link ok', ap_get($conn, $leg)['ceo_approval_id'] === null && in_array($leg, array_map('intval', array_column(ap_list($conn, actor($accTc), []), 'id')), true) && ap_lgt_link($conn, 0) === null);
    $ok = rejected(fn() => ap_transition($conn, actor($accStaff), $leg, 'START_REVIEW')) === null
        && rejected(fn() => ap_transition($conn, actor($accTc), $leg, 'APPROVE')) === null
        && rejected(fn() => ap_add_release($conn, actor($accStaff), $leg, '12000')) === null
        && rejected(fn() => ap_release_paid($conn, actor($cash), (int)ap_releases($conn, $leg)[0]['id'], 'NS-9')) === null;
    t('D legacy NULL-link ticket runs SUBMITTED -> IN_REVIEW -> APPROVED -> FOR_TREASURY -> PAID', $ok && ap_get($conn, $leg)['status'] === 'PAID');

    echo "== Scenario C: unlinked + pre-column ==\n";
    actor($mis);
    $u1 = ca_create($conn, ca_actor(), $ceoForm, null); $u2 = ca_create($conn, ca_actor(), $ceoForm, null);
    actor($ceo);
    $m1 = rejected(fn() => ca_decide($conn, ca_actor(), $u1, 'APPROVE', '', 'NORMAL'));
    $m2 = rejected(fn() => ca_decide($conn, ca_actor(), $u2, 'RETURN', 'Please add details'));
    t('C unlinked ca approve and return unchanged', $m1 === null && $m2 === null && ca_get($conn, $u1)['status'] === 'APPROVED' && ca_get($conn, $u2)['status'] === 'RETURNED', "$m1 | $m2");
    $created[] = $db2;
    $conn2 = mkdb($admin, $db2, $H, $U, $P, $PORT, $root, $M, $users);
    // access.php caches "schema ready" from the first DB, so clone the permissions table into B
    mysqli_query($conn2, "CREATE TABLE IF NOT EXISTS ordesk_user_module_permissions LIKE `$db1`.ordesk_user_module_permissions");
    mysqli_query($conn2, "INSERT IGNORE INTO ordesk_user_module_permissions SELECT * FROM `$db1`.ordesk_user_module_permissions");
    $GLOBALS['conn'] = $conn2;
    t('C fixture B lacks ceo_approval_id', !ap_lgt_ready($conn2));
    $idc = tk($conn2, 'ACC-T-0009', '50000.00', 'IN_REVIEW', $sc['id']);
    $m = rejected(fn() => ap_send_lgt($conn2, actor($accTc), $idc));
    t('C no column: SEND_LGT -> "LGT link is not installed yet."', $m === 'LGT link is not installed yet.' && ap_get($conn2, $idc)['status'] === 'IN_REVIEW', (string)$m);
    actor($mis);
    $u3 = ca_create($conn2, ca_actor(), $ceoForm, null);
    actor($ceo);
    $m = rejected(fn() => ca_decide($conn2, ca_actor(), $u3, 'APPROVE', '', 'NORMAL'));
    t('C no column: ca_decide works', $m === null && ca_get($conn2, $u3)['status'] === 'APPROVED', (string)$m);
    actor($accStaff);
    $feed = null; $m = rejected(function () use (&$feed, $conn2) { $feed = ordesk_collect_live_notifications($conn2, 200); });
    t('C no column: live feed builds', $m === null && is_array($feed) && isset($feed['items']), (string)$m);
} catch (Throwable $e) {
    t('check script ran without exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    foreach ($created as $d) mysqli_query($admin, "DROP DATABASE `$d`");
    foreach ([$db1, $db2] as $d) {
        $left = mysqli_query($admin, "SHOW DATABASES LIKE '$d'");
        echo ($left && mysqli_num_rows($left) === 0 ? "Fixture DB dropped: $d\n" : "WARNING fixture DB still exists: $d\n");
    }
    echo "\n$pass passed, $fail failed\n";
    exit($fail ? 1 : 0);
}
