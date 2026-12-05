<?php
/* Org Chart account E2E (CLI). Scratch DB cloned from the dev schema, dropped at the end; the real DB is never written. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2); $bin = 'C:/xampp/mysql/bin';
mysqli_report(MYSQLI_REPORT_OFF);
$db = 'ordesk_chk_orgc2_' . bin2hex(random_bytes(4));
$server = mysqli_connect('localhost', 'root', '') or exit("No DB server\n");
mysqli_query($server, "CREATE DATABASE `$db`");
exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
exec("\"$bin/mysql.exe\" -uroot $db < \"$root/migrations/V2_688_audit_personnel_update.sql\"");
$conn = mysqli_connect('localhost', 'root', '', $db); $GLOBALS['conn'] = $conn;
$pass = $fail = 0;
function ok($c, $l) { global $pass, $fail; if ($c) { $pass++; echo "PASS: $l\n"; } else { $fail++; echo "FAIL: $l\n"; } }
function q($s) { global $conn; $r = mysqli_query($conn, $s); if ($r === false) throw new RuntimeException(mysqli_error($conn)); return $r; }
ob_start();
require_once $root . '/helpers/bootstrap.php';
require_once $root . '/helpers/access.php';
require_once $root . '/helpers/security.php';
require_once $root . '/helpers/password_policy.php';
require_once $root . '/helpers/audit_directory.php';
require_once $root . '/helpers/audit_personnel.php';
require_once $root . '/helpers/org_chart.php';
ob_end_clean();
q("INSERT INTO users (id,full_name,email,password_hash,role,department,branch,status) VALUES (5001,'Glaiza Francisco','mgr@t.test','x','MANAGER','MANPOWER PLANNING','','ACTIVE')");
$_SESSION = ['user_id' => 5001, 'email' => 'mgr@t.test', 'full_name' => 'Glaiza Francisco', 'role' => 'MANAGER', 'department' => 'MANPOWER PLANNING', 'branch' => ''];
cvault_ensure($conn); orgc_ensure_schema($conn);
adir_profile('audit'); adir_ensure_schema($conn);
try { aper_require_schema($conn); } catch (Throwable $e) { echo "schema: " . $e->getMessage() . "\n"; }
q("INSERT INTO audit_directory (employee_code,full_name,status) VALUES ('E100','DELA CRUZ, JUAN','ACTIVE'),('E101','Resigned Person','RESIGN')");
$c = orgc_load($conn);
$pend = $c['sections'][1]['pending'] ?? [];
ok(count($pend) === 1 && $pend[0]['code'] === 'E100', 'ACTIVE directory employee without account is listed as pending (RESIGN is not)');
$r = orgc_auto_create_account($conn, 'E100');
ok($r['user_id'] > 0 && $r['email'] === 'juan.cruz@2log.ordesk', 'account created with generated email: ' . $r['email']);
$u = mysqli_fetch_assoc(q("SELECT * FROM users WHERE id=" . (int)$r['user_id']));
ok($u && $u['role'] === 'STAFF' && $u['department'] === 'AUDIT' && $u['status'] === 'ACTIVE', 'user is STAFF / AUDIT / ACTIVE');
ok(password_verify($r['password'], $u['password_hash']), 'login hash matches the shown temp password');
ok(cvault_reveal($conn, $r['user_id']) === $r['password'], 'vault holds the temp password');
$l = mysqli_fetch_assoc(q("SELECT * FROM audit_personnel_links WHERE user_id=" . (int)$r['user_id']));
ok($l !== null, 'account is linked to the directory employee');
$c = orgc_load($conn);
ok(empty($c['sections'][1]['pending']) && count($c['sections'][1]['staff']) === 1, 'employee moves from pending to Staff in the chart');
$threw = false; try { orgc_auto_create_account($conn, 'E100'); } catch (Throwable $e) { $threw = true; }
ok($threw, 'creating a second account for the same employee is refused');
$threw = false; try { orgc_auto_create_account($conn, 'E101'); } catch (Throwable $e) { $threw = true; }
ok($threw, 'RESIGN employee is refused');
$r2 = orgc_reset_password($conn, $r['user_id']);
$u2 = mysqli_fetch_assoc(q("SELECT password_hash FROM users WHERE id=" . (int)$r['user_id']));
ok(password_verify($r2['password'], $u2['password_hash']) && !password_verify($r['password'], $u2['password_hash']) && cvault_reveal($conn, $r['user_id']) === $r2['password'], 'reset password changes login hash and vault together');
$_SESSION = ['user_id' => 5001, 'role' => 'STAFF', 'department' => 'AUDIT'];
$threw = false; try { orgc_reset_password($conn, 5001); } catch (Throwable $e) { $threw = true; }
ok($threw, 'a Staff session cannot reset passwords');
$_SESSION = ['user_id' => 5001, 'role' => 'TC', 'department' => 'MIS', 'email' => 'x@t.test', 'branch' => ''];
ok(cvault_can_view() && cvault_can_view_target('STAFF') && !cvault_can_view_target('MANAGER') && !cvault_can_view_target('TC') && !cvault_can_view_target('ADMIN'), 'MIS TC sees Staff passwords only, not Manager/TC/Admin');
$_SESSION = ['user_id' => 5001, 'role' => 'MANAGER', 'department' => 'MANPOWER PLANNING', 'email' => 'x@t.test', 'branch' => ''];
ok(!cvault_can_view() && !cvault_can_view_target('STAFF'), 'Manpower Planning Manager cannot view passwords');
$_SESSION = ['user_id' => 5001, 'role' => 'AUDIT', 'department' => 'AUDIT', 'email' => 'x@t.test', 'branch' => ''];
ok(!cvault_can_view(), 'Audit user cannot view passwords');
$_SESSION = ['user_id' => 1, 'role' => 'ADMIN', 'department' => 'ADMIN', 'email' => 'a@t.test', 'branch' => ''];
ok(cvault_can_view() && cvault_can_view_target('MANAGER'), 'System Admin can view any account');
mysqli_query($server, "DROP DATABASE `$db`");
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
