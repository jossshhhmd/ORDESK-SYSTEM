<?php
/* V2.965 Admin Office Directory check (CLI). Fixture DB only; dropped at the end, also on failure.
 * 1 isolation + Audit regression, 2 access + accounts, 3 employment gate. Run: php tasks/admin-office-directory/check.php */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
mysqli_report(MYSQLI_REPORT_OFF);
$root = dirname(__DIR__, 2);
if (session_status() !== PHP_SESSION_ACTIVE) { session_id('aodcheck'); @session_start(); }
require_once "$root/helpers/access.php";
require_once "$root/helpers/audit_personnel.php";
$pass = 0; $fail = 0;
function ok($cond, $name) { global $pass, $fail; if ($cond) $pass++; else { $fail++; echo "FAIL: $name\n"; } }
$fixture = 'ordesk_chk_aod_' . bin2hex(random_bytes(4));
$keep = []; // keep connections alive so spl_object_id() is never reused between sub-cases
function conn_new() { global $fixture, $keep; $c = new mysqli('127.0.0.1', 'root', '', $fixture); $c->set_charset('utf8mb4'); return $keep[] = $c; }
function run_sql($c, $sql) { if (!$c->multi_query($sql)) throw new RuntimeException($c->error); do { if ($r = $c->store_result()) $r->free(); } while ($c->more_results() && $c->next_result()); if ($c->errno) throw new RuntimeException($c->error); }
$admin = new mysqli('127.0.0.1', 'root', '');
if ($admin->connect_errno) exit("No local MySQL\n");
try {
    $admin->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $c = conn_new();
    $ao = file_get_contents("$root/migrations/V2_965_admin_office_directory.sql");
    $auditSql = str_replace(['admin_office_directory_status_ledger', 'admin_office_directory', 'admin_office_personnel_links', 'admin_office_personnel_schema', '2965', "'admin_office%'"],
        ['audit_directory_status_ledger', 'audit_directory', 'audit_personnel_links', 'audit_personnel_schema', '2688', "'audit%'"], $ao);
    run_sql($c, "CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(160) NOT NULL DEFAULT '', email VARCHAR(160) NOT NULL DEFAULT '', password_hash VARCHAR(255) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL, department VARCHAR(40) NOT NULL, branch VARCHAR(80) NOT NULL DEFAULT '', sc_tag VARCHAR(80) NOT NULL DEFAULT '', status VARCHAR(10) NOT NULL DEFAULT 'ACTIVE', employee_code VARCHAR(40) NULL, UNIQUE KEY uq_personnel_employee_code (employee_code)) ENGINE=InnoDB;"
        . "CREATE TABLE audit_cal_personnel_assignments (inventory_id INT NOT NULL, kind VARCHAR(12) NOT NULL, employee_id INT NOT NULL, name_snapshot VARCHAR(160) NOT NULL, PRIMARY KEY (inventory_id,kind,employee_id), KEY idx_roster_employee (employee_id)) ENGINE=InnoDB;" . $auditSql);
    run_sql($c, "INSERT INTO users(id,role,department) VALUES (1,'STAFF','AUDIT'),(2,'STAFF','ADMIN OFFICE'),(3,'STAFF','ADMIN OFFICE'),(4,'STAFF','ADMIN OFFICE'),(5,'TC','ADMIN OFFICE'),(6,'MANAGER','ADMIN OFFICE')");

    // 1. Isolation + Audit regression. Gate tables absent first (scenario 3 part: nobody revoked before the SQL is imported).
    $s = pacc_state(conn_new(), 2); ok(pacc_eligible($s), 'AO tables absent: AO user not revoked');
    run_sql($c, $ao); run_sql($c, $ao); // migration rerunnable
    ok(adir_profile()['tables']['directory'] === 'audit_directory' && adir_profile()['module'] === 'AUDIT_DIRECTORY' && adir_profile()['route'] === 'audit_directory.php', 'default profile = audit');
    try { adir_profile('nope'); ok(false, 'unknown profile throws'); } catch (InvalidArgumentException $e) { ok(true, ''); }
    $c1 = conn_new();
    ok(aper_schema_ready($c1), 'audit schema ready');
    aper_query($c1, "INSERT INTO " . adir_t('directory') . " (employee_code,full_name,status) VALUES ('A-1','Audit One','ACTIVE')");
    adir_profile('admin_office');
    ok(aper_schema_ready($c1), 'AO schema ready (separate cache entry)');
    aper_query($c1, "INSERT INTO " . adir_t('directory') . " (employee_code,full_name,status) VALUES ('O-1','Office One','ACTIVE'),('O-2','Office Two','RESIGN')");
    ok((int)aper_query($c1,'SELECT COUNT(*) n FROM '.adir_t('directory'))[0]['n'] === 2 && aper_jobs() === [] && aper_position_error(str_repeat('x', 81)) !== '' && aper_position_error('Office Clerk') === '', 'AO list sees own rows; free-text Position');
    adir_profile('audit');
    ok((int)aper_query($c1,'SELECT COUNT(*) n FROM '.adir_t('directory'))[0]['n'] === 1 && aper_jobs() !== [], 'Audit list sees only its own row; job list intact');
    $c->query('ALTER TABLE admin_office_directory DROP COLUMN job_assignment');
    $c2 = conn_new(); ok(aper_schema_ready($c2), 'Audit still ready when an AO column is missing');
    adir_profile('admin_office'); ok(!aper_schema_ready($c2), 'AO not ready when its column is missing'); adir_profile('audit');
    $c->query("ALTER TABLE admin_office_directory ADD COLUMN job_assignment VARCHAR(40) NOT NULL DEFAULT ''");

    // 2. Access + accounts.
    $as = function ($id, $role, $dept) { $_SESSION['user_id'] = $id; $_SESSION['role'] = $role; $_SESSION['department'] = $dept; unset($_SESSION['ordesk_admin_actor']); };
    foreach ([['TC', 'ADMIN OFFICE', 'MANAGE'], ['MANAGER', 'ADMIN OFFICE', 'MANAGE'], ['STAFF', 'ADMIN OFFICE', 'NONE'], ['TC', 'AUDIT', 'NONE'], ['ADMIN', 'ADMIN OFFICE', 'NONE']] as [$r, $d, $want]) {
        $as(5, $r, $d); ok(ordesk_module_access_level('ADMIN_OFFICE_DIRECTORY') === $want, "access $r/$d = $want");
    }
    $as(5, 'TC', 'ADMIN OFFICE');
    ok(ordesk_admin_office_tc_can_manage_account(['id' => 2, 'role' => 'STAFF', 'department' => 'ADMIN OFFICE'])[0], 'AO TC manages STAFF/AO');
    ok(!ordesk_admin_office_tc_can_manage_account(['id' => 5, 'role' => 'STAFF', 'department' => 'ADMIN OFFICE'])[0], 'own account rejected');
    ok(!ordesk_admin_office_tc_can_manage_account(['id' => 6, 'role' => 'MANAGER', 'department' => 'ADMIN OFFICE'])[0], 'MANAGER rejected');
    ok(ordesk_admin_office_tc_can_manage_account(['id' => 1, 'role' => 'STAFF', 'department' => 'AUDIT'])[1] === 'You can only manage Staff accounts in the ADMIN OFFICE department.', 'STAFF/AUDIT rejected');
    ok(ordesk_audit_tc_can_manage_account(['id' => 1])[1] === 'Only Audit TC / Audit Manager can manage Audit staff accounts.', 'Audit wrapper keeps its message');
    // Task 9: System Admin cross-link negatives (an Audit TC cannot be linked into the AO directory and the reverse; acting admin blocked).
    require_once "$root/helpers/audit_personnel_admin.php";
    $c->query("INSERT INTO users(id,role,department) VALUES (7,'TC','AUDIT')");
    $as(8, 'ADMIN', 'ADMIN OFFICE'); ok(aper_admin_workspace_allowed(), 'direct System Admin may link');
    $_SESSION['ordesk_admin_actor'] = ['user_id' => 8]; ok(!aper_admin_workspace_allowed(), 'acting System Admin blocked'); unset($_SESSION['ordesk_admin_actor']);
    $throws = function ($id) use ($c1) { try { aper_admin_target($c1, $id); return false; } catch (RuntimeException $e) { return true; } };
    adir_profile('admin_office'); ok(!$throws(5) && $throws(7), 'AO profile: AO TC linkable, Audit TC rejected');
    adir_profile('audit'); ok(!$throws(7) && $throws(5), 'Audit profile: Audit TC linkable, AO TC rejected');

    // 3. Employment gate (links via the AO profile write the AO table only).
    adir_profile('admin_office');
    aper_query($c1, 'INSERT INTO ' . adir_t('links') . ' (employee_id,user_id) SELECT id,2 FROM admin_office_directory WHERE employee_code=\'O-1\'');
    aper_query($c1, 'INSERT INTO ' . adir_t('links') . ' (employee_id,user_id) SELECT id,3 FROM admin_office_directory WHERE employee_code=\'O-2\'');
    adir_profile('audit');
    aper_query($c1, "INSERT INTO audit_personnel_links (employee_id,user_id) SELECT id,1 FROM audit_directory WHERE employee_code='A-1'");
    ok((int)aper_query($c1, 'SELECT COUNT(*) n FROM audit_personnel_links')[0]['n'] === 1, 'AO links did not touch audit_personnel_links');
    $g = conn_new();
    ok(pacc_eligible(pacc_state($g, 1)), 'Audit-linked ACTIVE allowed');
    ok(pacc_eligible(pacc_state($g, 2)), 'AO-linked ACTIVE allowed');
    ok(!pacc_eligible(pacc_state($g, 3)), 'AO-linked RESIGN revoked');
    ok(pacc_eligible(pacc_state($g, 4)), 'unlinked allowed');
    $_SESSION = ['user_id' => 3, 'personnel_epochs' => [3 => 0]];
    try { pacc_enforce($g); ok(false, 'RESIGN enforce throws'); } catch (RuntimeException $e) { ok($e->getMessage() === 'PERSONNEL_ACCESS_REVOKED', 'RESIGN enforce throws'); }
    $c->query('ALTER TABLE admin_office_personnel_links DROP COLUMN access_epoch');
    $h = conn_new();
    ok(pacc_eligible(pacc_state($h, 1)) && !pacc_eligible(pacc_state($h, 4)), 'AO links incomplete: only ADMIN OFFICE users revoked');
} catch (Throwable $e) {
    $fail++; echo 'ERROR: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    foreach ($keep as $k) @$k->close();
    if (preg_match('/^ordesk_chk_aod_[a-f0-9]{8}$/D', $fixture)) $admin->query("DROP DATABASE IF EXISTS `$fixture`");
}
echo "PASS $pass / FAIL $fail\n";
exit($fail ? 1 : 0);
