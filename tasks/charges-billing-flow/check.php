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
    ok(visible($retail) === [1, 2, 5, 6], 'Retail sees own + every counted (legacy/SUBMITTED/APPROVED) charge on OMOA; counting starts at submit (V2.1003)');
    ok(acm_get_record($conn, 4, acm_scope_where($conn, $staff)) === null && acm_get_record($conn, 3, acm_scope_where($conn, $staff)) !== null, 'guessed out-of-scope id = null');
    ok(!acm_actor_can($staff, 'records') && acm_actor_can($staff, 'my') && !acm_actor_can($staff, 'post_record') && !acm_actor_can($adl, 'save_record') && !acm_actor_can($audit, 'billing_approve'), 'whitelist defaults');
    ok(acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE c.billing_status='SUBMITTED'") === 5, 'Billing badge = 5 SUBMITTED');

    /* Group 3: legacy + totals (before transitions) */
    $totalSql = "SELECT COALESCE(SUM(charge_amount),0) total FROM audit_charge_monitoring c WHERE " . acm_counted_sql('c');
    ok(abs((float)acm_rows($conn, $totalSql)[0]['total'] - 3600) < 0.01, 'dashboard total = legacy + SUBMITTED + APPROVED (3600): counted from submit, not after Receive');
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
    ok(try_t($billing, 'billing_approve', 3, '', $arIn) === 'ERR' && bs(3)['billing_status'] === 'SUBMITTED', 'approve before Receive is refused');
    ok(try_t($staff, 'billing_receive', 3) === '403' && try_t($billing, 'billing_receive', 3) === 'OK' && bs(3)['billing_status'] === 'RECEIVED', 'only Billing can Receive -> RECEIVED');
    ok(try_t($billing, 'billing_approve', 3) === 'ERR' && bs(3)['billing_status'] === 'RECEIVED', 'approve without Mode of payment fails');
    $b = null;
    ok(try_t($billing, 'billing_approve', 3, '', $arIn) === 'OK' && ($b = bs(3))['billing_status'] === 'APPROVED' && $b['status'] === 'POSTED' && $b['ar_no'] === '0001' && $b['ar_path'] && is_file($root . '/' . $b['ar_path']), 'approve with fields -> APPROVED + POSTED, AR 0001, file exists');
    ok(try_t($billing, 'billing_return', 3, 'Too late to return') === 'ERR' && bs(3)['billing_status'] === 'APPROVED', 'wrong from-state changes 0 rows');
    ok(try_t($staff9, 'billing_withdraw', 4, 'Entered twice') === 'OK' && ($b = bs(4))['billing_status'] === 'CANCELLED' && $b['status'] === 'CANCELLED' && $b['billing_reason'] === 'Entered twice', 'withdraw -> CANCELLED with reason');
    ok(abs((float)acm_rows($conn, $totalSql)[0]['total'] - 3200) < 0.01, 'withdrawn charge (400) leaves the total, approved charge stays counted (3200)');

    /* Group 3: delete-imported never touches flow rows */
    acm_delete_imported_audit_data($conn, 1, 'u1@test.local');
    $left = array_map('intval', array_column(acm_rows($conn, 'SELECT id FROM audit_charge_monitoring ORDER BY id'), 'id'));
    ok(!in_array(7, $left, true) && in_array(8, $left, true), 'delete-imported removes legacy import only, keeps flow row 8');

    /* S1: happy path + numbering */
    try_t($billing, 'billing_receive', 8);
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
    try_t($billing, 'billing_receive', 2);
    $r2 = try_t($billing, 'billing_approve', 2, '', $arIn);
    acm_ar_template_path('');
    ok($r2 === 'ERR' && $tmsg === 'Unable to create the Acknowledgement Receipt. The charge was not approved. Please try again.', 'S2 safe failure message (got: ' . $tmsg . ')');
    ok(bs(2)['billing_status'] === 'RECEIVED' && bs(2)['ar_no'] === null && $seq() === $seq0 && $arFiles() === $files0, 'S2 row stays RECEIVED, last_no unchanged, no new file');
    ok(try_t($billing, 'billing_approve_noar', 2) === 'OK' && ($b = bs(2))['billing_status'] === 'APPROVED' && $b['status'] === 'POSTED' && $b['ar_no'] === null && $seq() === $seq0 && $arFiles() === $files0, 'S2b Approve without AR -> APPROVED + POSTED, no AR, no number used');

    /* S3: billing_replace_ar removed + template token guard */
    ok(try_t($billing, 'billing_replace_ar', 3) === '403', 'S3 billing_replace_ar -> 403');
    $tz = new ZipArchive();
    $txml = $tz->open($root . '/templates/ar_template.docx') === true ? $tz->getFromName('word/document.xml') : false;
    $raw = $txml === false ? -1 : preg_match_all('/\{\{[A-Z_]+\}\}/', $txml);
    $inT = 0;
    if ($txml !== false && preg_match_all('#<w:t(?: [^>]*)?>([^<]*)</w:t>#', $txml, $tm)) foreach ($tm[1] as $t) $inT += preg_match_all('/\{\{[A-Z_]+\}\}/', $t);
    ok($raw > 0 && $raw === $inT, "S3 every template token sits inside one w:t (raw $raw, in w:t $inT)");
    ok($txml !== false && strpos($txml, '<w:drawing') === false, 'S3 template has 0 w:drawing');

    /* G4: Draft privacy, counting rule, Employee-copy sync (John 2026-12-02) */
    $ins = function ($id, $bs, $by, $amt = 1000) use ($conn, $q) {
        ok(mysqli_query($conn, "INSERT INTO audit_charge_monitoring (id,record_no,category,report_year,report_month,report_quarter,branch_section,status,billing_status,created_by,submitter_department,submitter_section,charge_amount,employee_name)
            VALUES ($id,'T-$id','LOST_PRODUCT',2026,1,1,'OMOA','DRAFT',{$q($bs)},$by,'FINANCE','ACCOUNTING',$amt,'Emp')"), "fixture $id: " . mysqli_error($conn));
    };
    $submitted0 = acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE c.billing_status='SUBMITTED'");
    $ins(20, 'DRAFT', 7); $ins(21, 'DRAFT', 2);
    $audit2 = as_user(12, 'STAFF', 'AUDIT');
    $see = function ($a, $id) { return in_array($id, visible($a), true); };
    ok($see($admin, 20) && $see($staff, 20) && $see($admin, 21) && $see($audit, 21), 'G4 Draft: author and System Admin see it');
    ok(!$see($audit, 20) && !$see($billing, 20) && !$see($adl, 20) && !$see($deptMgr, 20) && !$see($secMgr, 20) && !$see($retail, 20) && !$see($staff9, 20), 'G4 Draft by an Accounting staff is hidden from Audit, Billing, ADL, managers, branch, other staff');
    ok(!$see($audit2, 21) && !$see($billing, 21) && acm_get_record($conn, 21, acm_scope_where($conn, $audit2)) === null && acm_get_record($conn, 21, acm_scope_where($conn, $audit)) !== null, 'G4 Draft by an Audit user is hidden from other Audit users (guessed id = null)');
    ok(acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE c.billing_status='SUBMITTED'") === $submitted0, 'G4 Drafts add nothing to the Billing badge / bell queue (SUBMITTED count unchanged)');
    ok(acm_is_own_draft($staff, acm_get_record($conn, 20)) && !acm_is_own_draft($audit, acm_get_record($conn, 20)) && acm_is_own_draft($admin, acm_get_record($conn, 20)), 'G4 only the author (or Admin) may reopen a Draft');

    $stateSums = [null => 1, 'DRAFT' => 2, 'SUBMITTED' => 4, 'RECEIVED' => 8, 'RETURNED' => 16, 'APPROVED' => 32, 'CANCELLED' => 64, 'PENDING_LINK' => 128];
    $n = 30;
    foreach ($stateSums as $bsv => $amt) $ins($n++, $bsv === '' ? null : $bsv, 99, $amt);
    ok(abs((float)acm_rows($conn, "SELECT COALESCE(SUM(charge_amount),0) total FROM audit_charge_monitoring c WHERE c.id BETWEEN 30 AND 37 AND " . acm_counted_sql('c'))[0]['total'] - 173) < 0.01, 'G4 counted = legacy NULL + SUBMITTED + RECEIVED + APPROVED + PENDING_LINK (173); DRAFT, RETURNED, CANCELLED are not');

    $pairIds = function ($fid) { $p = acd_pair($GLOBALS['conn'], $fid); return $p ? [intval($p['financial_charge_id']), intval($p['employee_charge_id'])] : [0, 0]; };
    $countedPair = function ($fid) use ($conn, $pairIds) { [$f, $e] = $pairIds($fid); $r = acm_rows($conn, "SELECT COUNT(*) n, COALESCE(SUM(charge_amount),0) s FROM audit_charge_monitoring c WHERE c.id IN ($f,$e) AND " . acm_counted_sql('c'))[0]; return [intval($r['n']), (float)$r['s']]; };
    // acd_sync(create) needs the page's acm_q(), so the Employee copy + link are inserted by hand; acd_sync then only mirrors (the code under test).
    $mkCopy = function ($fid, $eid, $by) use ($conn) {
        ok(mysqli_query($conn, "INSERT INTO audit_charge_monitoring (id,record_no,category,report_year,report_month,report_quarter,branch_section,status,created_by,submitter_department,submitter_section,charge_amount,employee_name)
            SELECT $eid,'T-$eid','EMPLOYEE',report_year,report_month,report_quarter,branch_section,status,$by,submitter_department,submitter_section,charge_amount,employee_name FROM audit_charge_monitoring WHERE id=$fid")
            && mysqli_query($conn, "INSERT INTO audit_charge_details_links (financial_charge_id,employee_charge_id) VALUES ($fid,$eid)"), "copy $eid: " . mysqli_error($conn));
        acd_sync($GLOBALS['conn'], $fid, $by, "u$by@test.local", 'TEST_CREATE');
    };
    $ins(40, 'SUBMITTED', 7, 250);
    $mkCopy(40, 140, 7);
    [$f40, $e40] = $pairIds(40);
    ok($e40 > 0 && bs($e40)['billing_status'] === 'PENDING_LINK' && $countedPair(40) === [2, 500.0], 'G4 submitted charge + its Employee copy (For Receiving) both count at once (2 rows, 500)');
    ok(try_t($billing, 'billing_receive', 40) === 'OK' && bs(40)['billing_status'] === 'RECEIVED' && bs($e40)['billing_status'] === 'RECEIVED' && $countedPair(40) === [2, 500.0], 'G4 Receive does not double count (still 2 rows, 500)');
    ok(try_t($billing, 'billing_return', 40, 'Needs fixing now') === 'OK' && bs($e40)['billing_status'] === 'RETURNED_LINK' && $countedPair(40) === [0, 0.0], 'G4 Return after Receive un-counts the charge and its copy (copy = RETURNED_LINK, no second Returned bell)');
    ok(try_t($staff, 'billing_resubmit', 40) === 'OK' && try_t($billing, 'billing_receive', 40) === 'OK' && $countedPair(40) === [2, 500.0], 'G4 resubmit + Receive again counts once');
    ok(try_t($billing, 'billing_approve_noar', 40) === 'OK' && bs($e40)['billing_status'] === 'APPROVED' && $countedPair(40) === [2, 500.0], 'G4 Approve after Receive does not double count (still 2 rows, 500)');

    $ins(41, 'DRAFT', 7, 120);
    $mkCopy(41, 141, 7);
    [$f41, $e41] = $pairIds(41);
    ok($e41 > 0 && bs($e41)['billing_status'] === 'DRAFT' && $see($staff, $e41) && !$see($audit, $e41) && !$see($billing, $e41) && $countedPair(41) === [0, 0.0], 'G4 Draft Employee copy stays private and out of dashboards');
    mysqli_query($conn, "UPDATE audit_charge_monitoring SET billing_status='SUBMITTED' WHERE id=41");
    acd_sync($conn, 41, 7, 'u7@test.local', 'TEST_SUBMIT');
    ok(bs($e41)['billing_status'] === 'PENDING_LINK' && $see($audit, $e41) && $countedPair(41) === [2, 240.0], 'G4 submitting the Draft moves its copy to For Receiving, makes it visible and counts both at once');

    /* G5 (V2.1003): Charges Status rules - Reversal is MINUS, Cancel is not counted but still listed, whitelist, backfill */
    $ins(50, 'SUBMITTED', 7, -100); // a Reversal as save_record stores it
    $ins(51, 'SUBMITTED', 7, 80); mysqli_query($conn, "UPDATE audit_charge_monitoring SET charge_status='CANCEL' WHERE id=51");
    $ins(52, 'SUBMITTED', 7, 60); mysqli_query($conn, "UPDATE audit_charge_monitoring SET charge_status='COMPLETED' WHERE id=52");
    $sum = function ($ids) use ($conn) { return (float)acm_rows($conn, "SELECT COALESCE(SUM(charge_amount),0) total FROM audit_charge_monitoring c WHERE c.id IN ($ids) AND " . acm_counted_sql('c'))[0]['total']; };
    ok(abs($sum('50,52') - (-40)) < 0.01, 'G5 Reversal (-100) subtracts from the total: 60 + (-100) = -40');
    ok(abs($sum('51,52') - 60) < 0.01 && acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE c.id=51 AND " . acm_counted_sql('c')) === 0, 'G5 Cancel (80) is not counted');
    ok($see($audit, 51) && $see($retail, 51), 'G5 Cancel stays listed in Records (Audit and the charged branch) even though it is not totalled');
    ok(acm_charge_status_clean('') === 'COMPLETED' && acm_charge_status_clean(' reversal ') === null && acm_charge_status_clean('Reversal', 'REVERSAL') === 'REVERSAL' && acm_charge_status_clean('cancel') === 'CANCEL' && acm_charge_status_clean('Active') === null && acm_charge_status_clean('Active', 'ACTIVE') === 'ACTIVE', 'G5 Charges Status whitelist: default Completed, Reversal is no longer accepted (only a legacy stored value on its own record), unknown rejected');
    $sel = acm_charge_status_select('ACTIVE');
    ok(substr_count($sel, '<option') === 3 && strpos($sel, 'value="ACTIVE" selected') !== false && strpos(acm_charge_status_select(''), 'value="COMPLETED" selected') !== false && strpos(acm_charge_status_select(''), 'REVERSAL') === false && substr_count(acm_charge_status_select(''), '<option') === 2 && strpos(acm_charge_status_select('REVERSAL'), 'value="REVERSAL" selected') !== false, 'G5 dropdown: Completed/Cancel only (no Reversal) + the legacy value, default Completed');
    ok(acm_can_reverse(['status' => 'DRAFT', 'billing_status' => 'SUBMITTED']) && acm_can_reverse(['status' => 'DRAFT', 'billing_status' => 'RECEIVED']) && acm_can_reverse(['status' => 'POSTED', 'billing_status' => 'APPROVED']) && acm_can_reverse(['status' => 'POSTED', 'billing_status' => '']) && !acm_can_reverse(['status' => 'DRAFT', 'billing_status' => 'DRAFT']) && !acm_can_reverse(['status' => 'DRAFT', 'billing_status' => 'RETURNED']) && !acm_can_reverse(['status' => 'DRAFT', 'billing_status' => '']) && !acm_can_reverse(['status' => 'CANCELLED', 'billing_status' => 'APPROVED']) && !acm_can_reverse(['status' => 'REVERSED', 'billing_status' => 'APPROVED']), 'G5b Reverse eligibility: any submitted charge (Submitted/Received/Approved/legacy Posted); not Draft, Returned, Cancelled or already Reversed');

    // backfill SQL: copies stuck on PENDING_LINK follow a RECEIVED/APPROVED/CANCELLED main; SUBMITTED/RETURNED mains are left alone
    $bfId = 200; $bfExpect = [];
    foreach ([['RECEIVED', 'RECEIVED'], ['APPROVED', 'APPROVED'], ['CANCELLED', 'CANCELLED'], ['SUBMITTED', 'PENDING_LINK'], ['RETURNED', 'PENDING_LINK']] as [$mainBs, $expect]) {
        $fid = $bfId++; $eid = $bfId++;
        $ins($fid, $mainBs, 7, 10);
        ok(mysqli_query($conn, "INSERT INTO audit_charge_monitoring (id,record_no,category,report_year,report_month,report_quarter,branch_section,status,billing_status,created_by,charge_amount,employee_name) VALUES ($eid,'T-$eid','EMPLOYEE',2026,1,1,'OMOA','DRAFT','PENDING_LINK',7,10,'Emp')")
            && mysqli_query($conn, "INSERT INTO audit_charge_details_links (financial_charge_id,employee_charge_id) VALUES ($fid,$eid)"), "backfill fixture $mainBs: " . mysqli_error($conn));
        $bfExpect[$eid] = $expect;
    }
    $bfSql = file_get_contents($root . '/migrations/V2_1003_charges_copy_backfill.sql');
    ok(mysqli_query($conn, $bfSql) && stripos($bfSql, 'information_schema') === false, 'G5 backfill SQL runs: ' . mysqli_error($conn));
    $bfOk = true;
    foreach ($bfExpect as $eid => $expect) if (bs($eid)['billing_status'] !== $expect) $bfOk = false;
    ok($bfOk, 'G5 backfill: copy takes RECEIVED/APPROVED/CANCELLED from its main; SUBMITTED/RETURNED mains keep PENDING_LINK');
    ok(mysqli_query($conn, $bfSql) && mysqli_affected_rows($conn) === 0, 'G5 backfill is idempotent (second run changes 0 rows)');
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
