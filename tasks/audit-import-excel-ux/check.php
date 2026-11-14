<?php
// V2.867 Import Excel UX + Delete data. Run: php tasks/audit-import-excel-ux/check.php
// Throw-away fixture database (local XAMPP root) built from the migrations; dropped in finally.
$root = dirname(__DIR__, 2);
mysqli_report(MYSQLI_REPORT_OFF);
// Page/app helpers stubbed so the check needs no full app or module-permission tables.
function ordesk_can_manage_module($module) { return true; }
function ordesk_admin_actor_id() { return 0; }
function acal_log($conn, $action, $detail, $recordId, $userId, $userName) {}
require_once "$root/helpers/access.php";
require_once "$root/helpers/audit_field_reports.php"; // af_report_coordinator()
require_once "$root/helpers/audit_calendar.php";
require_once "$root/helpers/audit_calendar_daily.php";

$conn = new mysqli('127.0.0.1', 'root', '');
if ($conn->connect_errno) { echo "SKIP no local MySQL\n"; exit(1); }
$fixture = 'ordesk_chk_' . bin2hex(random_bytes(6));
$conn->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($fixture);
$conn->set_charset('utf8mb4');
$_SESSION = ['user_id' => 1, 'role' => 'TC', 'department' => 'AUDIT'];

$checks = [];
$throws = function (callable $fn, $code) { try { $fn(); return false; } catch (Throwable $e) { return $e->getCode() === $code; } };
$n = function ($sql, $v = []) use ($conn) { return (int) aper_query($conn, 'SELECT COUNT(*) n FROM ' . $sql, $v)[0]['n']; };
$native = function ($emp, $date, $requestId = null) use ($conn) {
    aper_query($conn, "INSERT INTO audit_cal_native_daily (employee_id,employee_name,activity_date,activity_text,origin,operation_key,request_id,actor_user_id,effective_user_id,actor_name,effective_name) VALUES (?,?,?,?,?,?,?,1,1,'TC Tester','TC Tester')",
        [$emp, 'Staff ' . $emp, $date, 'Head Office work', $requestId ? 'REQUEST' : 'HO', bin2hex(random_bytes(32)), $requestId]);
    return (int) mysqli_insert_id($conn);
};
$report = function ($key, $emp, $date) use ($conn) { aper_query($conn, "INSERT INTO audit_cal_daily_reports (activity_key,activity_date,employee_id,employee_name,remarks,actor_user_id,effective_user_id) VALUES (?,?,?,'x','done',1,1)", [$key, $date, $emp]); };
$instruction = function ($kind, $id, $emp) use ($conn) { aper_query($conn, "INSERT INTO audit_cal_assignment_instructions (source_kind,source_id,employee_id,section_code,remarks,created_actor_id,created_effective_id,updated_actor_id,updated_effective_id) VALUES (?,?,?,'GEN','note',1,1,1,1)", [$kind, $id, $emp]); };
$untouched = function () use ($n) { return [$n('audit_directory'), $n('audit_transpo_lines'), $n('audit_cal_time_off_requests'), $n('audit_cal_schedule_history')]; };

try {
    foreach (['audit_calendar_manual_requests', 'audit_calendar_daily_activities', 'audit_calendar_activity_corrections', 'audit_calendar_assignment_instructions', 'V2_837_audit_daily_activity_reports', 'V2_856_audit_schedule_history', 'V2_856_audit_master_items', 'V2_863_audit_transpo_liquidation'] as $m) {
        $conn->multi_query(file_get_contents("$root/migrations/$m.sql"));
        do { if ($r = $conn->store_result()) $r->free(); } while ($conn->more_results() && $conn->next_result());
    }
    $conn->query("CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(160), role VARCHAR(20), department VARCHAR(20), status VARCHAR(12)) ENGINE=InnoDB");
    $conn->query("INSERT INTO users VALUES (1,'TC Tester','TC','AUDIT','ACTIVE')");
    $conn->query("CREATE TABLE audit_directory (id INT PRIMARY KEY, full_name VARCHAR(160), status VARCHAR(12)) ENGINE=InnoDB");
    $conn->query("INSERT INTO audit_directory VALUES (5,'Ana','ACTIVE'),(6,'Ben','ACTIVE')");
    $conn->query("CREATE TABLE audit_cal_inventories (id INT PRIMARY KEY, source VARCHAR(12)) ENGINE=InnoDB");
    $conn->query("CREATE TABLE audit_cal_import_batches (id INT PRIMARY KEY) ENGINE=InnoDB");
    $checks['Fixture ready (corrections, requests, history, instructions)'] = acx_ready($conn) && acn_ready($conn) && ash_ready($conn) && aci_ready($conn);

    // ---- 1. Per-record delete: activity + report + instruction + correction; request-backed blocked; gate + confirm in the page
    $n1 = $native(5, '2026-11-02');
    $report('daily:native:' . $n1, 5, '2026-11-02');
    $instruction('NATIVE', $n1, 5);
    aper_query($conn, "INSERT INTO audit_cal_activity_corrections (source_kind,source_id,action,activity_date,employee_id,employee_name,activity_text,actor_user_id,effective_user_id,actor_name,effective_name) VALUES ('NATIVE',?,'EDIT','2026-11-02',5,'Ana','Edited text',1,1,'TC','TC')", [$n1]);
    $got = acx_delete_permanent($conn, ['NATIVE:' . $n1]);
    $checks['1 Per-record: counts 1/1/1/1'] = $got === ['activities' => 1, 'reports' => 1, 'instructions' => 1, 'corrections' => 1];
    $checks['1 Per-record: rows gone, DATA_DELETE history kept with corrected text'] = $n('audit_cal_native_daily WHERE id=?', [$n1]) === 0 && $n('audit_cal_daily_reports') === 0 && $n('audit_cal_assignment_instructions') === 0
        && $n("audit_cal_schedule_history WHERE source_kind='NATIVE' AND source_id=? AND event='DATA_DELETE' AND place_old='Edited text'", [$n1]) === 1;
    $req = $native(5, '2026-11-03', 9);
    $checks['1 Request-backed row blocked (409) and kept'] = $throws(function () use ($conn, $req) { acx_delete_permanent($conn, ['NATIVE:' . $req]); }, 409) && $n('audit_cal_native_daily WHERE id=?', [$req]) === 1;
    $_SESSION['role'] = 'STAFF';
    $checks['1 Non-TC refused (403)'] = $throws(function () use ($conn, $req) { acx_delete_permanent($conn, ['NATIVE:' . $req]); }, 403);
    $_SESSION['role'] = 'TC';
    $page = file_get_contents("$root/audit_calendar.php");
    $branch = strpos($page, "} elseif (\$action === 'delete_activity_permanent' || \$action === 'delete_data') {");
    $gate = strpos($page, "if (!\$canManage || !acal_can_reset_import()) throw new RuntimeException('Only the Audit Team Coordinator or System Admin can delete data.', 403);", (int) $branch);
    $confirm = strpos($page, "!== 'DELETE DATA') throw new RuntimeException(", (int) $branch);
    $call = strpos($page, 'acx_delete_permanent($conn', (int) $branch); // the branch comment also names the helper
    $checks['1 Page: 403 gate and DELETE DATA confirm run before any delete'] = $branch !== false && $gate !== false && $confirm !== false && $call !== false && $gate < $confirm && $confirm < $call
        && strpos($page, "\$calPayload['canDataDelete'] = \$canManage && acal_can_reset_import();") !== false;

    // ---- 2. Bulk delete by filter: blocked row, tamper, rollback, untouched tables
    aper_query($conn, "INSERT INTO audit_cal_daily_activities (activity_date,source_staff_key,source_staff_name,employee_id,employee_name,activity_text,source_sheet,source_cell,workbook_sha256,batch_id) VALUES ('2026-11-04',?,'BEN',6,'Ben','Imported work','DAILY','C4',?,1)", [str_repeat('a', 64), str_repeat('b', 64)]);
    $i1 = (int) mysqli_insert_id($conn);
    $report('daily:' . $i1, 6, '2026-11-04');
    $n3 = $native(6, '2026-11-05');
    $n4 = $native(5, '2026-11-06');
    $c = acx_delete_candidates($conn, [], '2026-11-01', '2026-11-30', 'BOTH');
    $byKey = array_column($c['rows'], null, 'key');
    $checks['2 Candidates: 4 rows, request row blocked, report flag'] = $c['total'] === 4 && $byKey['NATIVE:' . $req]['blocked'] !== '' && $byKey['IMPORTED:' . $i1]['has_report'] === true && $byKey['NATIVE:' . $n3]['blocked'] === '';
    $filter = ['staff' => ['6'], 'from' => '2026-11-01', 'to' => '2026-11-30', 'kind' => 'BOTH'];
    $before = $untouched();
    $checks['2 Key outside the filter rejected (422)'] = $throws(function () use ($conn, $n4, $filter) { acx_delete_permanent($conn, ['NATIVE:' . $n4], $filter); }, 422)
        && $throws(function () use ($conn, $req, $filter) { acx_delete_permanent($conn, ['NATIVE:' . $req], array_merge($filter, ['staff' => []])); }, 422);
    $checks['2 Forced failure rolls back the whole run (404)'] = $throws(function () use ($conn, $n4) { acx_delete_permanent($conn, ['NATIVE:' . $n4, 'NATIVE:999999']); }, 404) && $n('audit_cal_native_daily WHERE id=?', [$n4]) === 1;
    $checks['2 Failed runs changed nothing'] = $untouched() === $before;
    $got = acx_delete_permanent($conn, ['IMPORTED:' . $i1, 'NATIVE:' . $n3], $filter);
    $after = $untouched();
    $checks['2 Bulk: 2 activities + 1 report deleted'] = $got['activities'] === 2 && $got['reports'] === 1 && $n('audit_cal_daily_activities') === 0 && $n('audit_cal_native_daily WHERE id=?', [$n3]) === 0;
    $checks['2 Bulk: directory/transpo/time-off kept, one DATA_DELETE row per key'] = array_slice($after, 0, 3) === array_slice($before, 0, 3) && $after[3] === $before[3] + 2;

    // ---- 3. Clear-all: Transpo block, instruction orphans, RESET_IMPORT; history widths; packet pre-check
    $conn->query("INSERT INTO audit_cal_inventories VALUES (1,'IMPORT')");
    $instruction('INVENTORY', 1, 5);
    aper_query($conn, "INSERT INTO audit_transpo_lines (release_id,visit_date,inventory_id) VALUES (1,'2026-11-04',1)");
    $checks['3 Transpo line stops clear-all (409), nothing deleted'] = $throws(function () use ($conn) { acal_delete_imported_data($conn, 1, 'TC Tester'); }, 409) && $n('audit_cal_inventories') === 1 && $n('audit_cal_assignment_instructions') === 1;
    $conn->query('DELETE FROM audit_transpo_lines');
    acal_delete_imported_data($conn, 1, 'TC Tester');
    $checks['3 Clear-all: no orphan INVENTORY instructions, RESET_IMPORT recorded'] = $n('audit_cal_inventories') === 0 && $n("audit_cal_assignment_instructions WHERE source_kind='INVENTORY'") === 0 && $n("audit_cal_schedule_history WHERE event='RESET_IMPORT'") === 1;
    preg_match("/\\['CREATE', 'EDIT'[^\\]]*\\]/", file_get_contents("$root/helpers/audit_schedule_history.php"), $m);
    preg_match_all("/'([A-Z_]+)'/", $m[0] ?? '', $events);
    $checks['3 History events fit VARCHAR(12), DATA_DELETE + RESET_IMPORT listed, DELETE_IMPORT gone'] = in_array('DATA_DELETE', $events[1], true) && in_array('RESET_IMPORT', $events[1], true) && !in_array('DELETE_IMPORT', $events[1], true) && max(array_map('strlen', $events[1])) <= 12;
    $checks['3 Oversize daily preview rejected (422), small one passes'] = $throws(function () use ($conn) { acd_require_packet_room($conn, str_repeat('x', 70000), 100000); }, 422) && acd_require_packet_room($conn, 'x', 100000) === null;
} catch (Throwable $e) {
    $checks['Unexpected error: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()] = false;
} finally {
    if (preg_match('/^ordesk_chk_[a-f0-9]{12}$/D', $fixture)) { $conn->select_db('information_schema'); $conn->query("DROP DATABASE `$fixture`"); }
}

$fail = 0;
foreach ($checks as $name => $ok) { echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL; $fail += $ok ? 0 : 1; }
echo (count($checks) - $fail) . '/' . count($checks) . " PASS\n";
exit($fail ? 1 : 0);
