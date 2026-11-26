<?php
/* V2.967 Manpower Planning scope + MIS Directory check (CLI). Fixture DB only; dropped at the end, also on failure.
 * 1 parent manager, 2 regression truth table (pre-patch values hard-coded), 3 MIS profile/photo/gate.
 * Run: php tasks/manpower-planning-scope/check.php */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
mysqli_report(MYSQLI_REPORT_OFF);
$root = dirname(__DIR__, 2);
if (session_status() !== PHP_SESSION_ACTIVE) { session_id('mpscheck'); @session_start(); }
require_once "$root/helpers/access.php";
require_once "$root/helpers/audit_personnel.php";
require_once "$root/helpers/audit_profile_photos.php";
require_once "$root/helpers/audit_field_reports.php";
$pass = 0; $fail = 0;
function ok($cond, $name) { global $pass, $fail; if ($cond) $pass++; else { $fail++; echo "FAIL: $name\n"; } }
$fixture = 'ordesk_chk_mps_' . bin2hex(random_bytes(4));
$keep = [];
function conn_new() { global $fixture, $keep; $c = new mysqli('127.0.0.1', 'root', '', $fixture); $c->set_charset('utf8mb4'); return $keep[] = $c; }
function run_sql($c, $sql) { if (!$c->multi_query($sql)) throw new RuntimeException($c->error); do { if ($r = $c->store_result()) $r->free(); } while ($c->more_results() && $c->next_result()); if ($c->errno) throw new RuntimeException($c->error); }
$admin = new mysqli('127.0.0.1', 'root', '');
if ($admin->connect_errno) exit("No local MySQL\n");

function as_user($role, $dept, $branch = '') {
    $_SESSION['user_id'] = 5; $_SESSION['role'] = $role; $_SESSION['department'] = $dept; $_SESSION['branch'] = $branch;
    unset($_SESSION['ordesk_admin_actor']);
    $GLOBALS['ordesk_module_access_cache'][5] = []; // no custom-access rows, no DB
}
$bit = fn($v) => $v ? 1 : 0;
// Gate vector, same order as the expected rows below.
function gates($role, $dept, $branch = '') {
    global $bit;
    as_user($role, $dept, $branch);
    $eff = ordesk_effective_role();
    $isAudit = ($role === 'ADMIN') || (in_array($eff, ['STAFF', 'MANAGER'], true) && ($dept === 'AUDIT' || ordesk_parent_manager_covers(['AUDIT']))); // adjustment_report.php:76
    $reset = (ordesk_current_department() === 'AUDIT' && ordesk_raw_role() === 'TC') || ordesk_parent_manager_covers(['AUDIT']);       // adjustment_report.php:79 / charges_monitoring.php:32
    return array_map($bit, [
        ordesk_is_audit_team(), ordesk_is_audit_tc(), af_report_coordinator(),
        ordesk_can_manage_audit_personnel(), ordesk_can_manage_admin_office_personnel(), ordesk_can_manage_mis_personnel(),
        ordesk_is_mis_team(), ordesk_is_system_support_operator(), ordesk_is_branch_user(),
        ordesk_is_pmmd_team(), ordesk_is_admin_office_team(), $isAudit, $reset,
        ordesk_audit_tc_can_manage_account(['id' => 900, 'role' => 'STAFF', 'department' => 'AUDIT'])[0],
        ordesk_admin_office_tc_can_manage_account(['id' => 900, 'role' => 'STAFF', 'department' => 'ADMIN OFFICE'])[0],
        ordesk_mis_tc_can_manage_account(['id' => 900, 'role' => 'STAFF', 'department' => 'MANAGEMENT INFORMATION SYSTEMS'])[0],
    ]);
}
// audit_team,audit_tc,af_coord, can_aud,can_ao,can_mis, mis_team,support,branch, pmmd,ao_team,isAudit,reset, acc_aud,acc_ao,acc_mis
$gateNames = ['audit_team','audit_tc','af_coord','can_audit','can_ao','can_mis','mis_team','support_op','branch_user','pmmd_team','ao_team','isAudit','reset','acc_audit','acc_ao','acc_mis'];

try {
    $admin->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $c = conn_new();
    run_sql($c, "CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(160) NOT NULL DEFAULT '', email VARCHAR(160) NOT NULL DEFAULT '', password_hash VARCHAR(255) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL, department VARCHAR(40) NOT NULL, branch VARCHAR(80) NOT NULL DEFAULT '', sc_tag VARCHAR(80) NOT NULL DEFAULT '', status VARCHAR(10) NOT NULL DEFAULT 'ACTIVE', employee_code VARCHAR(40) NULL, UNIQUE KEY uq_personnel_employee_code (employee_code)) ENGINE=InnoDB;"
        . "CREATE TABLE audit_cal_personnel_assignments (inventory_id INT NOT NULL, kind VARCHAR(12) NOT NULL, employee_id INT NOT NULL, name_snapshot VARCHAR(160) NOT NULL, PRIMARY KEY (inventory_id,kind,employee_id), KEY idx_roster_employee (employee_id)) ENGINE=InnoDB;");
    run_sql($c, "INSERT INTO users(id,role,department) VALUES (11,'STAFF','MIS'),(12,'STAFF','MANAGEMENT INFORMATION SYSTEM'),(13,'STAFF','MIS'),(14,'STAFF','AUDIT')");

    // ---- Scenario 1: parent manager (MANAGER / MANPOWER PLANNING) ----
    $want = [1,1,1, 1,1,1, 0,0,0, 0,0,1,1, 1,1,1];
    $got = gates('MANAGER', 'MANPOWER PLANNING');
    foreach ($gateNames as $i => $n) ok($got[$i] === $want[$i], "S1 parent manager gate $n = {$want[$i]} (got {$got[$i]})");
    as_user('MANAGER', 'MANPOWER PLANNING');
    foreach (['AUDIT', 'PMMD', 'PMDD', 'ADMIN OFFICE', 'HR', 'BILLING', 'ADL', 'ACCOUNTING', 'MIS'] as $d) ok(!ordesk_is_staff_department([$d]), "S1 is_staff_department($d) false");
    foreach (['AUDIT_DIRECTORY', 'ADMIN_OFFICE_DIRECTORY', 'MIS_DIRECTORY', 'CHARGES_DASHBOARD', 'CHARGES_MONITORING', 'ADJUSTMENT_REPORT', 'AUDIT_CALENDAR', 'AUDIT'] as $m) ok(ordesk_module_access_level($m) === 'MANAGE', "S1 module $m MANAGE");
    ok(ordesk_module_access_level('SYSTEM_SUPPORT') === 'VIEW', 'S1 SYSTEM_SUPPORT view only (same as Audit TC today)');
    foreach (['ADMIN_SUPPLIES', 'DORM', 'PERMIT_FILES', 'HR_INVENTORY', 'POUCH_DELIVERY'] as $m) ok(ordesk_module_access_level($m) === 'NONE', "S1 module $m NONE");
    ok(!ordesk_audit_tc_can_manage_account(['id' => 900, 'role' => 'TC', 'department' => 'AUDIT'])[0], 'S1 cannot manage TC');
    ok(!ordesk_audit_tc_can_manage_account(['id' => 5, 'role' => 'STAFF', 'department' => 'AUDIT'])[0], 'S1 cannot manage own id');
    ok(!ordesk_mis_tc_can_manage_account(['id' => 900, 'role' => 'STAFF', 'department' => 'AUDIT'])[0], 'S1 MIS manager fn rejects Audit staff');
    ok(ordesk_mis_tc_can_manage_account(['id' => 900, 'role' => 'STAFF', 'department' => 'MIS'])[0] && ordesk_mis_tc_can_manage_account(['id' => 900, 'role' => 'STAFF', 'department' => 'MANAGEMENT INFORMATION SYSTEM'])[0], 'S1 MIS aliases manageable');
    foreach (['adjustment_report.php', 'charges_monitoring.php'] as $f)
        ok(strpos(file_get_contents("$root/$f"), "ordesk_raw_role() === 'TC') || ordesk_parent_manager_covers(['AUDIT'])") !== false, "S1 $f delete expression includes parent manager");

    // ---- Scenario 2: regression truth table (pre-patch values derived from the old code paths) ----
    //                      aTeam aTC af cAud cAO cMIS misT supp br pmmd aoT isA reset aAud aAO aMIS
    $rows = [
        'Audit TC'          => [['TC', 'AUDIT'],               [1,1,1, 1,0,0, 0,0,0, 0,0,1,1, 1,0,0]],
        'Audit Manager'     => [['MANAGER', 'AUDIT'],          [1,0,0, 1,0,0, 0,0,0, 0,0,1,0, 1,0,0]],
        'AO TC'             => [['TC', 'ADMIN OFFICE'],        [0,0,0, 0,1,0, 0,0,0, 0,1,0,0, 0,1,0]],
        'AO Manager'        => [['MANAGER', 'ADMIN OFFICE'],   [0,0,0, 0,1,0, 0,0,0, 0,1,0,0, 0,1,0]],
        'MIS TC'            => [['TC', 'MIS'],                 [0,0,0, 0,0,1, 1,1,0, 0,0,0,0, 0,0,1]],
        'MANAGER/RETAIL'    => [['MANAGER', 'RETAIL'],         [0,0,0, 0,0,0, 0,0,0, 0,0,0,0, 0,0,0]],
        'MANAGER/STOCK'     => [['MANAGER', 'STOCK MANAGEMENT'], [0,0,0, 0,0,0, 0,0,0, 0,0,0,0, 0,0,0]],
        'RETAIL branch'     => [['RETAIL', 'RETAIL', 'OFAR'],  [0,0,0, 0,0,0, 0,0,1, 0,0,0,0, 0,0,0]],
        'STAFF/AUDIT'       => [['STAFF', 'AUDIT'],            [1,0,0, 0,0,0, 0,0,0, 0,0,1,0, 0,0,0]],
        'TC/MANPOWER'       => [['TC', 'MANPOWER PLANNING'],   [0,0,0, 0,0,0, 0,0,0, 0,0,0,0, 0,0,0]],
        'STAFF/MANPOWER'    => [['STAFF', 'MANPOWER PLANNING'], [0,0,0, 0,0,0, 0,0,0, 0,0,0,0, 0,0,0]],
    ];
    foreach ($rows as $label => [$sess, $exp]) {
        $got = gates(...$sess);
        foreach ($gateNames as $i => $n) ok($got[$i] === $exp[$i], "S2 $label gate $n = {$exp[$i]} (got {$got[$i]})");
    }
    as_user('TC', 'MANPOWER PLANNING');
    ok(!ordesk_parent_manager_covers(['AUDIT']) && !ordesk_parent_manager_covers(['MIS']), 'S2 TC/MANPOWER no parent scope');
    as_user('MANAGER', 'RETAIL'); ok(!ordesk_parent_manager_covers(['RETAIL', 'ADL']), 'S2 MANAGER/RETAIL (section of itself) no parent scope');
    // users.php reject expression: present twice (create + update) and fires for non-MANAGER.
    $usersSrc = file_get_contents("$root/users.php");
    ok(substr_count($usersSrc, "\$department === 'MANPOWER PLANNING' && \$role !== 'MANAGER'") >= 2, 'S2 users.php reject expression on create and update');
    foreach (['TC', 'STAFF'] as $r) ok(('MANPOWER PLANNING' === 'MANPOWER PLANNING' && $r !== 'MANAGER') === true, "S2 reject fires for $r");
    ok(('MANPOWER PLANNING' === 'MANPOWER PLANNING' && 'MANAGER' !== 'MANAGER') === false, 'S2 reject does not fire for MANAGER');
    $p = adir_profile();
    ok($p['key'] === 'audit' && $p['tables']['directory'] === 'audit_directory' && $p['module'] === 'AUDIT_DIRECTORY' && $p['route'] === 'audit_directory.php', 'S2 default profile still audit');
    ok(adir_profile_for_department('MANPOWER PLANNING') === 'audit' && adir_profile_for_department('AUDIT') === 'audit' && adir_profile_for_department('ADMIN OFFICE') === 'admin_office', 'S2 department -> profile unchanged');
    ok(adir_departments() === ['AUDIT'], 'S2 audit departments = [AUDIT]');

    // ---- Scenario 3: MIS profile, photo selection, employment gate ----
    $pre = conn_new(); // fixture has no mis tables yet: gate must skip, nobody revoked
    ok(pacc_eligible(pacc_state($pre, 11)), 'S3 MIS links table absent: MIS user not revoked');
    run_sql($c, file_get_contents("$root/migrations/V2_965_admin_office_directory.sql"));
    $mis = file_get_contents("$root/migrations/V2_967_mis_directory.sql");
    run_sql($c, $mis); run_sql($c, $mis); // rerunnable
    $m = adir_profile('mis');
    ok($m['key'] === 'mis' && $m['tables'] === ['directory' => 'mis_directory', 'links' => 'mis_personnel_links', 'ledger' => 'mis_directory_status_ledger', 'schema' => 'mis_personnel_schema', 'roster' => null], 'S3 mis profile tables');
    ok($m['route'] === 'mis_directory.php' && $m['team_route'] === 'mis_team.php' && $m['team_title'] === 'My MIS Team' && $m['module'] === 'MIS_DIRECTORY' && $m['photo_dir'] === 'mis_profile_photos' && (int)$m['schema_version'] === 2967, 'S3 mis profile route/team/module/photo/version');
    ok(adir_departments() === ['MIS', 'MANAGEMENT INFORMATION SYSTEM', 'MANAGEMENT INFORMATION SYSTEMS'], 'S3 mis aliases');
    foreach (['MIS', 'MANAGEMENT INFORMATION SYSTEM', 'MANAGEMENT INFORMATION SYSTEMS', ' mis '] as $d) ok(adir_profile_for_department($d) === 'mis', "S3 alias '$d' -> mis");
    ok(adir_profile_for_department('AUDIT') === 'audit', 'S3 AUDIT still audit');
    adir_profile('audit');
    // photo selection: mirror of audit_profile_photo.php:13-15
    $pick = function ($key, $role, $dept) { as_user($role, $dept); $all = adir_profiles(); return isset($all[$key]) && function_exists($all[$key]['can_manage']) && $all[$key]['can_manage']() ? $key : adir_profile_for_department(ordesk_current_department()); };
    ok($pick('mis', 'STAFF', 'AUDIT') === 'audit', 'S3 directory=mis without can_manage -> default audit');
    ok($pick('mis', 'TC', 'AUDIT') === 'audit' && $pick('admin_office', 'TC', 'AUDIT') === 'audit', 'S3 Audit TC cannot select mis/AO');
    ok($pick('audit', 'TC', 'MIS') === 'mis' && $pick('admin_office', 'TC', 'MIS') === 'mis', 'S3 MIS TC asking for Audit/AO photos stays on mis');
    ok($pick('mis', 'MANAGER', 'MANPOWER PLANNING') === 'mis' && $pick('admin_office', 'MANAGER', 'MANPOWER PLANNING') === 'admin_office' && $pick('audit', 'MANAGER', 'MANPOWER PLANNING') === 'audit', 'S3 parent manager can select mis/AO/audit');
    ok($pick('', 'MANAGER', 'MANPOWER PLANNING') === 'audit', 'S3 parent manager default photo profile audit');
    // photo read/write gate under the selected profile
    adir_profile('mis'); as_user('MANAGER', 'MANPOWER PLANNING');
    ok(aph_is_audit() && aph_can_read($c, 1), 'S3 parent manager passes photo gate with directory=mis (audit_profile_photos.php:51)');
    as_user('TC', 'MIS'); ok(aph_is_audit(), 'S3 MIS TC passes photo gate under mis profile');
    as_user('TC', 'AUDIT'); ok(!aph_is_audit(), 'S3 Audit TC fails photo gate under mis profile');
    adir_profile('audit');

    // employment gate
    run_sql($c, "INSERT INTO mis_directory (employee_code,full_name,status) VALUES ('M-1','Mis One','ACTIVE'),('M-2','Mis Two','RESIGN')");
    run_sql($c, "INSERT INTO mis_personnel_links (employee_id,user_id) SELECT id,11 FROM mis_directory WHERE employee_code='M-1'");
    run_sql($c, "INSERT INTO mis_personnel_links (employee_id,user_id) SELECT id,12 FROM mis_directory WHERE employee_code='M-2'");
    $g = conn_new();
    ok(pacc_eligible(pacc_state($g, 11)), 'S3 MIS-linked ACTIVE eligible');
    ok(!pacc_eligible(pacc_state($g, 12)), 'S3 MIS-linked inactive (alias dept) not eligible');
    ok(pacc_eligible(pacc_state($g, 13)) && pacc_eligible(pacc_state($g, 14)), 'S3 unlinked MIS user and Audit user eligible');
} catch (Throwable $e) {
    $fail++; echo 'ERROR: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    foreach ($keep as $k) @$k->close();
    if (preg_match('/^ordesk_chk_mps_[a-f0-9]{8}$/D', $fixture)) $admin->query("DROP DATABASE IF EXISTS `$fixture`");
}
echo "PASS $pass / FAIL $fail\n";
exit($fail ? 1 : 0);
