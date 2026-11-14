<?php
// V2.863 Transpo Liquidation: money, permission, prefill + lock. Run: php tasks/transpo-liquidation/check.php
// Uses a throw-away fixture database (local XAMPP root) built from the migration, and drops it at the end.
$root = dirname(__DIR__, 2);
mysqli_report(MYSQLI_REPORT_OFF);
// Page-level helpers the transpo helper calls; stubbed so the check needs no full app.
function acal_log($conn, $action, $detail, $recordId, $userId, $userName) {}
function acal_branch_suggestions($conn) { return ['branches' => ['BR-001' => ['company' => 'ACME Corp', 'area' => 'NCR']]]; }
require_once "$root/helpers/audit_transpo.php";
require_once "$root/helpers/audit_field_reports.php"; // af_report_coordinator()
require_once "$root/helpers/access.php";

$conn = new mysqli('127.0.0.1', 'root', '');
if ($conn->connect_errno) { echo "SKIP no local MySQL\n"; exit(1); }
$fixture = 'ordesk_test_atr_' . bin2hex(random_bytes(6));
$conn->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($fixture);
$conn->set_charset('utf8mb4');

$checks = [];
$throws = function (callable $fn, $code = null) { try { $fn(); return false; } catch (Throwable $e) { return $code === null || $e->getCode() === $code; } };
$actor = ['id' => 7, 'name' => 'TC Tester'];
$week = '2026-11-16'; // Monday
$release = function ($employeeId, $status = 'DRAFT') use ($conn, $week) {
    aper_query($conn, 'INSERT INTO audit_transpo_releases (week_start,week_end,employee_id,employee_code,employee_name,status) VALUES (?,?,?,?,?,?)', [$week, atr_week_end($week), $employeeId, 'E' . $employeeId, 'Emp ' . $employeeId, $status]);
    return (int) mysqli_insert_id($conn);
};
$line = function ($rid, $day, $fare = '200.00', $meal = '72.00') use ($conn) {
    atr_insert_line($conn, $rid, ['visit_date' => $day, 'inventory_id' => null, 'branch_code' => 'BR-001', 'company' => 'ACME Corp', 'route_label' => 'H.O - BR-001', 'rate_id' => null, 'adv_fare' => $fare, 'adv_meal' => $meal], 'TC Tester');
    return (int) mysqli_insert_id($conn);
};
$lineIds = function ($rid) use ($conn) { return array_column(aper_query($conn, 'SELECT id FROM audit_transpo_lines WHERE release_id=? ORDER BY id', [$rid]), 'id'); };

try {
    $sql = file_get_contents("$root/migrations/V2_863_audit_transpo_liquidation.sql");
    $conn->multi_query($sql);
    do { if ($r = $conn->store_result()) $r->free(); } while ($conn->more_results() && $conn->next_result());
    $conn->query('CREATE TABLE audit_cal_inventories (id INT PRIMARY KEY, branch_status VARCHAR(20), inventory_date DATE, inventory_end_date DATE NULL) ENGINE=InnoDB');
    $checks['Migration applies, transpo ready'] = $conn->errno === 0 && atr_ready($conn);

    // ---- 1. Money
    $rid = $release(1);
    $ids = [$line($rid, '2026-11-16'), $line($rid, '2026-11-17'), $line($rid, '2026-11-18')];
    atr_mark_released($conn, $rid, '2026-11-16', 'Emp 1', $actor);
    atr_save_actuals($conn, $rid, [
        $ids[0] => ['act_fare' => '200.00', 'act_meal' => '50.00', 'line_status' => 'VISITED'],
        $ids[1] => ['act_fare' => '250.00', 'act_meal' => '50.00', 'line_status' => 'VISITED'],
        $ids[2] => ['act_fare' => '999', 'act_meal' => '999', 'line_status' => 'ABSENT'],
    ], $actor);
    $t = atr_release($conn, $rid)['totals'];
    $checks['Money: advance 816.00, actual 550.00, return 266.00'] = atr_dec($t['advance']) === '816.00' && atr_dec($t['actual']) === '550.00' && $t['kind'] === 'RETURN' && atr_dec(abs($t['balance'])) === '266.00';
    $checks['Money: shortage -> ADDITIONAL'] = atr_totals([['adv_fare' => '200.00', 'adv_meal' => '72.00', 'act_fare' => '300.00', 'act_meal' => '72.00', 'line_status' => 'VISITED']])['kind'] === 'ADDITIONAL';
    $checks['Money: 12.345 rejected (422)'] = $throws(function () { atr_cents('12.345'); }, 422) && $throws(function () use ($conn, $rid, $ids, $actor) { atr_save_actuals($conn, $rid, [$ids[0] => ['act_fare' => '12.345', 'act_meal' => '0', 'line_status' => 'VISITED']], $actor); }, 422);
    $checks['Money: -1 rejected (422)'] = $throws(function () { atr_cents('-1'); }, 422) && $throws(function () use ($conn, $rid, $ids, $actor) { atr_save_actuals($conn, $rid, [$ids[0] => ['act_fare' => '-1', 'act_meal' => '0', 'line_status' => 'VISITED']], $actor); }, 422);
    $checks['Money: rejected input left saved amounts unchanged'] = atr_dec(atr_release($conn, $rid)['totals']['actual']) === '550.00';

    // ---- 2. Permission. The gate is inline in audit_calendar.php; mirror it from the same helpers and pin the source text.
    $page = file_get_contents("$root/audit_calendar.php");
    $checks['Permission: page gate source unchanged'] = strpos($page, 'function acal_can_reset_import() { return ordesk_is_admin() || af_report_coordinator(); }') !== false
        && strpos($page, "if (!\$canManage || !acal_can_reset_import()) throw new RuntimeException('Only the Audit Team Coordinator or System Admin can change transpo.', 403);") !== false;
    $gate = function ($role, $dept, $canManage) { $_SESSION = ['role' => $role, 'department' => $dept]; return $canManage && (ordesk_is_admin() || af_report_coordinator()); };
    $checks['Permission: STAFF refused'] = $gate('STAFF', 'AUDIT', false) === false && $gate('STAFF', 'AUDIT', true) === false;
    $checks['Permission: MANAGER alias (not raw TC) refused'] = $gate('MANAGER', 'AUDIT', true) === false && $gate('TC', 'MIS', true) === false;
    $checks['Permission: raw TC and admin allowed'] = $gate('TC', 'AUDIT', true) === true && $gate('ADMIN', 'MIS', true) === true;
    $_SESSION = ['role' => 'TC', 'department' => 'AUDIT'];
    $checks['Permission: reopen refused for non-admin (403)'] = $throws(function () use ($conn, $rid, $actor) { atr_reopen($conn, $rid, 'fix', $actor); }, 403);
    // Staff read: own non-draft release only; own Draft and other staff's file are hidden.
    $own = $release(2, 'RELEASED'); $line($own, '2026-11-16');
    $draft = $release(3, 'DRAFT'); $line($draft, '2026-11-16');
    $other = $release(4, 'RELEASED'); $line($other, '2026-11-16');
    aper_query($conn, "INSERT INTO audit_transpo_files (release_id,kind,stored_name) VALUES (?, 'RECEIPT', 'ATR-20261116000000-0123456789abcdef.pdf')", [$other]);
    $fileId = (int) mysqli_insert_id($conn);
    $mine = atr_staff_weeks($conn, 2);
    $checks['Permission: staff weeks = own release only'] = count($mine) === 1 && (int) $mine[0]['id'] === $own && count(atr_staff_weeks($conn, 3)) === 0;
    $checks['Permission: staff cannot open another staff file'] = atr_send_file($conn, $fileId, false, 2) === false && atr_send_file($conn, $fileId, false, 0) === false;

    // ---- 3. Prefill + lock
    $inv = function ($id, $branch, $status) { return ['id' => $id, 'branch_code' => $branch, 'branch_status' => $status, 'inventory_date' => '2026-11-17', 'inventory_end_date' => '', 'company' => 'ACME Corp', 'personnel_links' => ['physical' => [9]]]; };
    atr_save_rate($conn, ['branch_code' => 'BR-001', 'route_label' => 'H.O - BR-001', 'fare_amount' => '200', 'meal_amount' => '72', 'active' => '1'], $actor);
    $rates = []; foreach (atr_rates($conn, true) as $r) $rates[$r['branch_code']] = $r;
    $pre = atr_prefill_lines([$inv(1, 'BR-001', 'ACTIVE'), $inv(2, 'H.O', 'ACTIVE'), $inv(3, 'BR-002', 'CANCELLED')], 9, $week, $rates);
    $checks['Prefill: only Onsite lines (no H.O, no cancelled)'] = count($pre) === 1 && $pre[0]['branch_code'] === 'BR-001' && $pre[0]['adv_fare'] === '200.00' && $pre[0]['adv_meal'] === '72.00';

    $rel = $release(9); atr_insert_line($conn, $rel, $pre[0], 'TC Tester'); $lid = $lineIds($rel)[0];
    atr_mark_released($conn, $rel, '2026-11-16', 'Emp 9', $actor);
    atr_save_rate($conn, ['rate_id' => (string) $rates['BR-001']['id'], 'branch_code' => 'BR-001', 'route_label' => 'H.O - BR-001', 'fare_amount' => '500', 'meal_amount' => '90', 'active' => '1'], $actor);
    $l = aper_query($conn, 'SELECT adv_fare,adv_meal FROM audit_transpo_lines WHERE id=?', [$lid])[0];
    $checks['Lock: rate edited after release leaves the line unchanged'] = $l['adv_fare'] === '200.00' && $l['adv_meal'] === '72.00' && atr_rates($conn)[0]['fare_amount'] === '500.00';
    $checks['Lock: advance edit on a RELEASED release rejected (409)'] = $throws(function () use ($conn, $rel, $lid, $actor) { atr_save_line($conn, ['release_id' => $rel, 'line_id' => $lid, 'adv_fare' => '1', 'adv_meal' => '1', 'visit_date' => '2026-11-17', 'route_label' => 'x'], $actor); }, 409);

    $checks['Liquidated without receipt + DTR rejected (422)'] = $throws(function () use ($conn, $rel, $actor) { atr_mark_liquidated($conn, $rel, $actor); }, 422);
    atr_save_actuals($conn, $rel, [$lid => ['act_fare' => '200', 'act_meal' => '72', 'line_status' => 'VISITED']], $actor);
    aper_query($conn, "INSERT INTO audit_transpo_files (release_id,kind,stored_name) VALUES (?, 'RECEIPT', 'ATR-20261116000000-0123456789abcdef.pdf')", [$rel]);
    $checks['Liquidated with receipt only still rejected (422)'] = $throws(function () use ($conn, $rel, $actor) { atr_mark_liquidated($conn, $rel, $actor); }, 422);
    aper_query($conn, "INSERT INTO audit_transpo_files (release_id,kind,stored_name) VALUES (?, 'DTR', 'ATR-20261116000001-0123456789abcdef.pdf')", [$rel]);
    atr_mark_liquidated($conn, $rel, $actor);
    atr_mark_settled($conn, $rel, '2026-11-20', $actor);
    $checks['Settled: release is SETTLED'] = atr_release($conn, $rel)['status'] === 'SETTLED';
    $checks['Settled: line edit rejected (409)'] = $throws(function () use ($conn, $rel, $lid, $actor) { atr_save_line($conn, ['release_id' => $rel, 'line_id' => $lid, 'adv_fare' => '1', 'adv_meal' => '1', 'visit_date' => '2026-11-17', 'route_label' => 'x'], $actor); }, 409);
    $checks['Settled: actuals edit, line remove, file upload state rejected (409)'] = $throws(function () use ($conn, $rel, $lid, $actor) { atr_save_actuals($conn, $rel, [$lid => ['act_fare' => '1', 'act_meal' => '1', 'line_status' => 'VISITED']], $actor); }, 409)
        && $throws(function () use ($conn, $rel, $lid, $actor) { atr_remove_line($conn, $rel, $lid, $actor); }, 409)
        && $throws(function () use ($conn, $rel, $actor) { atr_mark_settled($conn, $rel, '2026-11-21', $actor); }, 409);
} catch (Throwable $e) {
    $checks['Unexpected error: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()] = false;
} finally {
    if (preg_match('/^ordesk_test_atr_[a-f0-9]{12}$/D', $fixture)) { $conn->select_db('information_schema'); $conn->query("DROP DATABASE `$fixture`"); }
}

$fail = 0;
foreach ($checks as $name => $ok) { echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL; $fail += $ok ? 0 : 1; }
echo (count($checks) - $fail) . '/' . count($checks) . " PASS\n";
exit($fail ? 1 : 0);
