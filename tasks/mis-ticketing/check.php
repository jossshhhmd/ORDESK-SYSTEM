<?php
// V2.858 MIS Ticketing rules. Run: php tasks/mis-ticketing/check.php
// Uses a throw-away fixture database (local XAMPP root) and drops it at the end.
$root = dirname(__DIR__, 2);
require_once "$root/helpers/mis_ticketing.php";
mysqli_report(MYSQLI_REPORT_OFF);
$conn = new mysqli('127.0.0.1', 'root', '');
if ($conn->connect_errno) { echo "SKIP no local MySQL\n"; exit(1); }
$fixture = 'ordesk_test_mis_' . bin2hex(random_bytes(6));
$conn->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($fixture);
$conn->set_charset('utf8mb4');

$checks = [];
$throws = function (callable $fn) { try { $fn(); return false; } catch (InvalidArgumentException $e) { return true; } };
$migrate = function () use ($conn, $root) {
    $conn->multi_query(file_get_contents("$root/migrations/V2_858_mis_ticketing.sql"));
    do { if ($r = $conn->store_result()) $r->free(); } while ($conn->more_results() && $conn->next_result());
    return $conn->errno === 0;
};
$who = function ($id, $role, $branch, $mis) { return ['id' => $id, 'email' => "u$id@test", 'name' => "User $id", 'role' => $role, 'branch' => $branch, 'is_mis' => $mis, 'is_branch' => $role === 'RETAIL' && $branch !== '']; };
$brA = $who(1, 'RETAIL', 'BR-A', false);
$brB = $who(2, 'RETAIL', 'BR-B', false);
$mis = $who(3, 'STAFF', '', true);
$hr = $who(4, 'STAFF', '', false);
$logCount = function ($id) use ($conn) { return count(mt_logs($conn, $id)); };

try {
    $checks['Not ready before migration'] = !mt_ready($conn);
    $checks['Migration applies + rerun safe'] = $migrate() && $migrate() && mt_ready($conn);
    $checks['17 categories, 14 for branch, 17 for MIS'] = count(mt_categories()) === 17 && count(mt_allowed_categories($brA)) === 14 && count(mt_allowed_categories($mis)) === 17;

    $ok = true;
    foreach (array_keys(mt_allowed_categories($brA)) as $k) $ok = $ok && mt_create($conn, $brA, ['category' => $k, 'title' => "Test $k"]) > 0;
    $checks['Branch can file every branch category'] = $ok;
    $checks['Branch MIS-only category rejected'] = $throws(function () use ($conn, $brA) { mt_create($conn, $brA, ['category' => 'mis_cctv', 'title' => 'Sneaky']); });
    $checks['Unknown category rejected'] = $throws(function () use ($conn, $brA) { mt_create($conn, $brA, ['category' => 'nope', 'title' => 'Bad']); });
    $checks['Short title rejected'] = $throws(function () use ($conn, $brA) { mt_create($conn, $brA, ['category' => 'cctv', 'title' => 'x']); });
    $checks['Non-branch non-MIS rejected'] = $throws(function () use ($conn, $hr) { mt_create($conn, $hr, ['category' => 'cctv', 'title' => 'HR try']); });

    $id = mt_create($conn, $brA, ['category' => 'internet', 'title' => 'No internet', 'priority' => 'URGENT', 'branch' => 'BR-B']);
    $t = mt_get($conn, $id);
    $checks['Branch ticket pinned to session branch'] = $t['request_branch'] === 'BR-A' && $t['status'] === 'PENDING' && $t['priority'] === 'URGENT' && $logCount($id) === 1;
    $checks['MIS cannot file tickets'] = $throws(function () use ($conn, $mis) { mt_create($conn, $mis, ['category' => 'mis_cctv', 'title' => 'Internal CCTV check']); });

    $checks['Branch sees only own branch'] = count(mt_list($conn, $brA, [])) === 15 && count(mt_list($conn, $brB, [])) === 0;
    $checks['MIS sees all'] = count(mt_list($conn, $mis, [])) === 15;
    $checks['Filters work'] = count(mt_list($conn, $mis, ['category' => 'internet'])) === 2 && count(mt_list($conn, $mis, ['q' => 'No internet'])) === 1 && count(mt_list($conn, $mis, ['branch' => 'br-a'])) === 15;
    $checks['Other branch cannot view'] = !mt_can_view($t, $brB) && mt_can_view($t, $brA) && mt_can_view($t, $mis);
    $checks['Pending count'] = mt_pending_count($conn) === 15;
    $s = mt_summary($conn, $mis);
    $checks['Summary counts + branch scope'] = $s['pending'] === 15 && $s['urgent'] === 1 && $s['completed_month'] === 0 && mt_summary($conn, $brB)['pending'] === 0;
    $checks['Urgent filter'] = count(mt_list($conn, $mis, ['priority' => 'URGENT'])) === 1;

    $checks['Branch cannot update status'] = $throws(function () use ($conn, $brA, $id) { mt_update($conn, $brA, $id, 'COMPLETED', ''); });
    $checks['Reject needs remark'] = $throws(function () use ($conn, $mis, $id) { mt_update($conn, $mis, $id, 'REJECTED', ''); });
    $checks['Invalid status rejected'] = $throws(function () use ($conn, $mis, $id) { mt_update($conn, $mis, $id, 'CANCELLED', ''); });
    mt_update($conn, $mis, $id, 'IN_PROGRESS', 'Checking router');
    $checks['MIS moves to In Progress + logs'] = mt_get($conn, $id)['status'] === 'IN_PROGRESS' && $logCount($id) === 2;
    $checks['No back to Pending'] = $throws(function () use ($conn, $mis, $id) { mt_update($conn, $mis, $id, 'PENDING', 'x'); });
    $checks['Branch cannot cancel In Progress'] = $throws(function () use ($conn, $brA, $id) { mt_cancel($conn, $brA, $id); });
    mt_update($conn, $mis, $id, 'COMPLETED', 'Router restarted');
    $t = mt_get($conn, $id);
    $checks['Completed sets resolved_at'] = $t['status'] === 'COMPLETED' && $t['resolved_at'] !== null && $logCount($id) === 3;
    $s = mt_summary($conn, $brA);
    $checks['Summary after complete'] = $s['completed_month'] === 1 && $s['urgent'] === 0 && $s['pending'] === 14;
    $checks['Completed is locked'] = $throws(function () use ($conn, $mis, $id) { mt_update($conn, $mis, $id, 'COMPLETED', 'more'); });

    $cid = mt_list($conn, $brA, ['category' => 'cctv'])[0]['id'];
    $checks['Other branch cannot cancel'] = $throws(function () use ($conn, $brB, $cid) { mt_cancel($conn, $brB, $cid); });
    mt_cancel($conn, $brA, $cid);
    $checks['Branch cancels pending'] = mt_get($conn, $cid)['status'] === 'CANCELLED' && $throws(function () use ($conn, $mis, $cid) { mt_update($conn, $mis, $cid, 'IN_PROGRESS', ''); });
} catch (Throwable $e) {
    $checks['Unexpected error: ' . $e->getMessage()] = false;
} finally {
    $conn->query("DROP DATABASE IF EXISTS `$fixture`");
}

$fail = 0;
foreach ($checks as $name => $pass) { echo ($pass ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$pass) $fail++; }
echo ($fail ? "$fail FAILED" : 'ALL PASS') . ' (' . count($checks) . " checks)\n";
exit($fail ? 1 : 0);
