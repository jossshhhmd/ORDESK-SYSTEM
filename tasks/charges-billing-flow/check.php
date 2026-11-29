<?php
/* Charges billing flow check (3 groups + 3 AR scenarios). CLI only. Fixture DB ordesk_chk_cbf_<random> is created and
   dropped here; the real DB is never opened. Approve generates a real AR .docx under private_storage/charge_billing;
   every fixture ar_path file (and dirs this run created) is removed at the end. save_record/post_record are not run here. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$H = getenv('ORDESK_DB_HOST') ?: 'localhost';
$U = getenv('ORDESK_DB_USER') ?: 'root';
$P = getenv('ORDESK_DB_PASS') ?: '';
$PORT = (int)(getenv('ORDESK_DB_PORT') ?: 3306);
mysqli_report(MYSQLI_REPORT_OFF);

$arDir = $root . '/private_storage/charge_billing';
$arDirExisted = is_dir($arDir);
$arFiles = function () use ($arDir) { return glob($arDir . '/*/*/*.docx') ?: []; };

$db = 'ordesk_chk_cbf_' . bin2hex(random_bytes(4));
$server = mysqli_connect($H, $U, $P, '', $PORT) or exit("No DB server\n");
mysqli_query($server, "CREATE DATABASE `$db`");
$conn = mysqli_connect($H, $U, $P, $db, $PORT);
$GLOBALS['conn'] = $conn;
mysqli_query($conn, "SET SESSION sql_mode=''");
$fail = 0; $pass = 0;
function ok($cond, $label) { global $fail, $pass; if ($cond) { $pass++; } else { $fail++; echo "FAIL: $label\n"; } }
function as_user($id, $role, $dept, $branch = '') { $_SESSION = ['user_id' => $id, 'role' => $role, 'department' => $dept, 'branch' => $branch, 'email' => "u$id@test.local"]; return acm_actor(); }
function try_t($a, $action, $id, $reason = '', $fields = []) {
    global $conn, $tmsg;
    $tmsg = '';
    try { acm_billing_transition($conn, $a, $action, $id, $reason, $fields); return 'OK'; } catch (Throwable $e) { $tmsg = $e->getMessage(); return $e->getCode() === 403 ? '403' : 'ERR'; }
}
function bs($id) { global $conn; return mysqli_fetch_assoc(mysqli_query($conn, "SELECT billing_status,status,resubmit_count,billing_reason,ar_path,ar_no,ar_company,ar_name FROM audit_charge_monitoring WHERE id=" . intval($id))); }
function visible($a) { global $conn; return array_map('intval', array_column(acm_rows($conn, "SELECT c.id FROM audit_charge_monitoring c WHERE " . acm_scope_where($conn, $a) . " ORDER BY c.id"), 'id')); }

try {
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/charges_monitoring.php';
    require_once $root . '/helpers/charges_details.php';
    require_once $root . '/helpers/charges_items.php';
    for ($i = 0; $i < 2; $i++) { acm_ensure_schema($conn); acd_ensure_schema($conn); aci_ensure_schema($conn); }
    ok(acm_column_exists($conn, 'audit_charge_monitoring', 'billing_status') && acm_column_exists($conn, 'audit_charge_monitoring', 'ar_name'), 'schema columns added (ensure ran twice)');

    // id, branch, status, billing_status, created_by, submitter dept/section/branch, amount, import_hash
    $rows = [
        [1, 'OMOA', 'POSTED', null, 2, null, null, null, 100, ''],
        [2, 'OMOA', 'DRAFT', 'SUBMITTED', 2, 'MANPOWER PLANNING', 'AUDIT', null, 200, ''],
        [3, 'HO01', 'DRAFT', 'SUBMITTED', 7, 'FINANCE', 'ACCOUNTING', null, 300, ''],
        [4, 'HO01', 'DRAFT', 'SUBMITTED', 9, 'FINANCE', 'CASH MANAGEMENT', null, 400, ''],
        [5, 'OMOA', 'DRAFT', 'SUBMITTED', 8, 'RETAIL', 'RETAIL', 'OMOA', 500, ''],
        [6, 'OMOA', 'POSTED', 'APPROVED', 2, 'MANPOWER PLANNING', 'AUDIT', null, 600, ''],
        [7, 'XYZ', 'POSTED', null, 2, null, null, null, 700, 'h1'],
        [8, 'XYZ', 'DRAFT', 'SUBMITTED', 2, 'MANPOWER PLANNING', 'AUDIT', null, 800, 'h2'],
    ];
    $q = function ($v) use ($conn) { return $v === null ? 'NULL' : "'" . mysqli_real_escape_string($conn, (string)$v) . "'"; };
    foreach ($rows as $r) {
        ok(mysqli_query($conn, "INSERT INTO audit_charge_monitoring (id,record_no,category,report_year,report_month,report_quarter,branch_section,status,billing_status,created_by,submitter_department,submitter_section,submitter_branch,charge_amount,import_hash)
            VALUES ({$r[0]},'T-{$r[0]}','LOST_PRODUCT',2026,1,1,{$q($r[1])},{$q($r[2])},{$q($r[3])},{$r[4]},{$q($r[5])},{$q($r[6])},{$q($r[7])},{$r[8]},{$q($r[9])})"), "fixture row {$r[0]}: " . mysqli_error($conn));
    }
    ok(mysqli_query($conn, "UPDATE audit_charge_monitoring SET employee_name='Juan Dela Cruz' WHERE id=3"), 'fixture row 3 employee_name: ' . mysqli_error($conn));
    $items8 = json_encode([
        ['code' => 'A & B <x>', 'particular' => '', 'quantity' => 1, 'unit_price' => 500, 'amount' => 500],
        ['code' => 'C-2', 'particular' => 'plain item', 'quantity' => 2, 'unit_price' => 150, 'amount' => 300],
    ]);
    ok(mysqli_query($conn, "INSERT INTO audit_charge_item_details (charge_id,items_json) VALUES (8,'" . mysqli_real_escape_string($conn, $items8) . "')"), 'fixture row 8 items: ' . mysqli_error($conn));

    /* Group 2: scope per role */
    $admin = as_user(1, 'ADMIN', 'ADMIN');
    $audit = as_user(2, 'STAFF', 'AUDIT');
    $billing = as_user(3, 'STAFF', 'BILLING');
    $adl = as_user(4, 'STAFF', 'ADL');
    $deptMgr = as_user(5, 'MANAGER', 'FINANCE');
    $secMgr = as_user(6, 'MANAGER', 'ACCOUNTING');
    $staff = as_user(7, 'STAFF', 'ACCOUNTING');
    $retail = as_user(8, 'RETAIL', 'RETAIL', 'OMOA');
    $staff9 = as_user(9, 'STAFF', 'CASH MANAGEMENT');
    $kinds = [[$admin, 'ADMIN'], [$audit, 'AUDIT'], [$billing, 'BILLING'], [$adl, 'ADL'], [$deptMgr, 'DEPT_MANAGER'], [$secMgr, 'SECTION_MANAGER'], [$staff, 'STAFF'], [$retail, 'RETAIL']];
    foreach ($kinds as [$a, $k]) ok($a['kind'] === $k, "kind $k (got {$a['kind']})");
    ok($secMgr['dept'] === 'FINANCE' && $secMgr['section'] === 'ACCOUNTING', 'section manager parent = FINANCE');
    $all = [1, 2, 3, 4, 5, 6, 7, 8];
    ok(visible($admin) === $all && visible($audit) === $all && visible($billing) === $all, 'Admin/Audit/Billing see all');
    ok(visible($adl) === [1, 2, 5, 6], 'ADL sees only the 6 branches');
    ok(visible($deptMgr) === [3, 4], 'dept manager sees every Finance section');
    ok(visible($secMgr) === [3] && visible($staff) === [3], 'section manager + staff see own section/rows');
    ok(visible($retail) === [1, 5, 6], 'Retail sees own + Audit-made APPROVED/legacy on OMOA, not SUBMITTED');
    ok(acm_get_record($conn, 4, acm_scope_where($conn, $staff)) === null && acm_get_record($conn, 3, acm_scope_where($conn, $staff)) !== null, 'guessed out-of-scope id = null');
    ok(!acm_actor_can($staff, 'records') && acm_actor_can($staff, 'my') && !acm_actor_can($staff, 'post_record') && !acm_actor_can($adl, 'save_record') && !acm_actor_can($audit, 'billing_approve'), 'whitelist defaults');
    ok(acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE c.billing_status='SUBMITTED'") === 5, 'Billing badge = 5 SUBMITTED');

    /* Group 3: legacy + totals (before transitions) */
    $totalSql = "SELECT COALESCE(SUM(charge_amount),0) total FROM audit_charge_monitoring c WHERE c.billing_status IS NULL OR c.billing_status='APPROVED'";
    ok(abs((float)acm_rows($conn, $totalSql)[0]['total'] - 1400) < 0.01, 'dashboard total = legacy + APPROVED only (1400)');
    $queue = array_map('intval', array_column(acm_rows($conn, "SELECT id FROM audit_charge_monitoring c WHERE c.billing_status='SUBMITTED'"), 'id'));
    ok(!in_array(1, $queue, true) && !in_array(7, $queue, true), 'legacy NULL rows never in the Billing queue');

    /* Group 1: transitions */
    ok(try_t($billing, 'billing_return', 3, 'bad') === 'ERR' && bs(3)['billing_status'] === 'SUBMITTED', 'return with a short reason fails');
    ok(try_t($billing, 'billing_return', 3, 'Missing receipt copy') === 'OK' && bs(3)['billing_status'] === 'RETURNED', 'return -> RETURNED');
    ok(acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE c.billing_status='RETURNED' AND " . acm_scope_where($conn, $staff)) === 1, 'submitter badge = 1 RETURNED');
    ok(try_t($staff9, 'billing_resubmit', 3) === 'ERR' && bs(3)['billing_status'] === 'RETURNED', 'other section cannot resubmit (not found)');
    ok(try_t($staff, 'billing_resubmit', 3) === 'OK' && bs(3)['billing_status'] === 'SUBMITTED' && intval(bs(3)['resubmit_count']) === 1, 'resubmit -> SUBMITTED, count 1');
    $arIn = ['pay_mode' => 'Cash', 'ref_no' => 'REF-1', 'id_no' => 'E-77'];
    ok(try_t($staff, 'billing_approve', 3, '', $arIn) === '403', 'non-Billing approve -> 403');
    ok(try_t($billing, 'billing_approve', 3) === 'ERR' && bs(3)['billing_status'] === 'SUBMITTED', 'approve without Mode of payment fails');
    $b = null;
    ok(try_t($billing, 'billing_approve', 3, '', $arIn) === 'OK' && ($b = bs(3))['billing_status'] === 'APPROVED' && $b['status'] === 'POSTED' && $b['ar_no'] === '0001' && $b['ar_path'] && is_file($root . '/' . $b['ar_path']), 'approve with fields -> APPROVED + POSTED, AR 0001, file exists');
    ok(try_t($billing, 'billing_return', 3, 'Too late to return') === 'ERR' && bs(3)['billing_status'] === 'APPROVED', 'wrong from-state changes 0 rows');
    ok(try_t($staff9, 'billing_withdraw', 4, 'Entered twice') === 'OK' && ($b = bs(4))['billing_status'] === 'CANCELLED' && $b['status'] === 'CANCELLED' && $b['billing_reason'] === 'Entered twice', 'withdraw -> CANCELLED with reason');
    ok(abs((float)acm_rows($conn, $totalSql)[0]['total'] - 1700) < 0.01, 'APPROVED charge now counted (1700)');

    /* Group 3: delete-imported never touches flow rows */
    acm_delete_imported_audit_data($conn, 1, 'u1@test.local');
    $left = array_map('intval', array_column(acm_rows($conn, 'SELECT id FROM audit_charge_monitoring ORDER BY id'), 'id'));
    ok(!in_array(7, $left, true) && in_array(8, $left, true), 'delete-imported removes legacy import only, keeps flow row 8');

    /* S1: happy path + numbering */
    ok(try_t($billing, 'billing_approve', 8, '', $arIn) === 'OK' && ($b = bs(8))['ar_no'] === '0002' && $b['billing_status'] === 'APPROVED' && $b['ar_path'] && is_file($root . '/' . $b['ar_path']), 'S1 row 8 approved with AR 0002: ' . $tmsg);
    $zip = new ZipArchive();
    $xml = ($b && $b['ar_path'] && $zip->open($root . '/' . $b['ar_path']) === true) ? $zip->getFromName('word/document.xml') : false;
    @$zip->close(); // an open handle keeps the file locked on Windows and blocks the cleanup unlink
    $dom = new DOMDocument();
    ok($xml !== false && $dom->loadXML($xml), 'S1 document.xml is valid XML');
    ok($xml !== false && strpos($xml, '{{') === false, 'S1 no unreplaced {{ token');
    ok($xml !== false && preg_match_all('#<w:tr[ >]#', $xml) === 3, 'S1 3 table rows (header + 2 items)');
    ok($xml !== false && strpos($xml, 'A &amp; B &lt;x&gt;') !== false, 'S1 item description escaped');
    ok(acm_ar_vat_split(179000) === [159821, 19179], 'S1 VAT split 179000');
    $vatOk = true;
    foreach (array_merge(range(1, 3000), [99999, 179000, 12345678, 99999999]) as $g) { [$n, $v] = acm_ar_vat_split($g); if ($n + $v !== $g || $n <= 0 && $g > 1) $vatOk = false; }
    ok($vatOk, 'S1 net + vat === gross for sample amounts');

    /* S2: forced failure via missing template (row 2 stays SUBMITTED) */
    $seq = function () use ($conn) { return acm_rows($conn, "SELECT last_no FROM audit_charge_ar_sequences")[0]['last_no'] ?? null; };
    $seq0 = $seq(); $files0 = $arFiles();
    acm_ar_template_path($root . '/templates/does_not_exist.docx');
    $r2 = try_t($billing, 'billing_approve', 2, '', $arIn);
    acm_ar_template_path('');
    ok($r2 === 'ERR' && $tmsg === 'Unable to create the Acknowledgement Receipt. The charge was not approved. Please try again.', 'S2 safe failure message (got: ' . $tmsg . ')');
    ok(bs(2)['billing_status'] === 'SUBMITTED' && bs(2)['ar_no'] === null && $seq() === $seq0 && $arFiles() === $files0, 'S2 row stays SUBMITTED, last_no unchanged, no new file');

    /* S3: billing_replace_ar removed + template token guard */
    ok(try_t($billing, 'billing_replace_ar', 3) === '403', 'S3 billing_replace_ar -> 403');
    $tz = new ZipArchive();
    $txml = $tz->open($root . '/templates/ar_template.docx') === true ? $tz->getFromName('word/document.xml') : false;
    $raw = $txml === false ? -1 : preg_match_all('/\{\{[A-Z_]+\}\}/', $txml);
    $inT = 0;
    if ($txml !== false && preg_match_all('#<w:t(?: [^>]*)?>([^<]*)</w:t>#', $txml, $tm)) foreach ($tm[1] as $t) $inT += preg_match_all('/\{\{[A-Z_]+\}\}/', $t);
    ok($raw > 0 && $raw === $inT, "S3 every template token sits inside one w:t (raw $raw, in w:t $inT)");
    ok($txml !== false && strpos($txml, '<w:drawing') === false, 'S3 template has 0 w:drawing');
} catch (Throwable $e) {
    $fail++;
    echo 'FAIL: exception ' . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    acm_ar_template_path('');
    if (isset($conn) && ($pr = mysqli_query($conn, "SELECT ar_path FROM audit_charge_monitoring WHERE ar_path IS NOT NULL"))) {
        while ($pf = mysqli_fetch_assoc($pr)) if (strpos($pf['ar_path'], 'private_storage/charge_billing/') === 0) @unlink($root . '/' . $pf['ar_path']);
    }
    foreach (glob($arDir . '/*/*', GLOB_ONLYDIR) ?: [] as $d) @rmdir($d);
    foreach (glob($arDir . '/*', GLOB_ONLYDIR) ?: [] as $d) @rmdir($d);
    if (!$arDirExisted) @rmdir($arDir);
    @mysqli_close($conn);
    mysqli_query($server, "DROP DATABASE IF EXISTS `$db`");
}
echo ($fail ? 'FAILED' : 'PASSED') . " ($pass passed, $fail failed)\n";
exit($fail ? 1 : 0);
