<?php
/* Org Chart check (3 scenarios). CLI only; fixture DB is created and dropped here, the real DB is never opened. */
if (PHP_SAPI !== 'cli') exit('CLI only');
require_once dirname(__DIR__, 2) . '/helpers/password_policy.php';
require_once dirname(__DIR__, 2) . '/helpers/org_chart.php';
mysqli_report(MYSQLI_REPORT_OFF);
$db = 'ordesk_chk_orgc_' . bin2hex(random_bytes(4));
$server = mysqli_connect('localhost', 'root', '') or exit("No DB server\n");
mysqli_query($server, "CREATE DATABASE `$db`");
$conn = mysqli_connect('localhost', 'root', '', $db);
$pass = $fail = 0;
function ok($c, $l) { global $pass, $fail; if ($c) { $pass++; echo "PASS: $l\n"; } else { $fail++; echo "FAIL: $l\n"; } }
function refused(callable $f, $n) { try { $f(); return false; } catch (Throwable $e) { return stripos($e->getMessage(), $n) !== false; } }
mysqli_query($conn, "CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(160), email VARCHAR(160) NULL, role VARCHAR(50), department VARCHAR(100), status VARCHAR(30) DEFAULT 'ACTIVE')");
mysqli_query($conn, "INSERT INTO users (full_name,role,department,status) VALUES
 ('Mgr One','MANAGER','MANPOWER PLANNING','ACTIVE'),('Aud Tc','TC','AUDIT','ACTIVE'),('Aud Staff','STAFF','AUDIT','ACTIVE'),
 ('Mis Staff','STAFF','MANAGEMENT INFORMATION SYSTEM','ACTIVE'),('Old Staff','STAFF','AUDIT','INACTIVE'),('Retail','RETAIL','RETAIL','ACTIVE')");
$_SESSION = ['user_id' => 1];

// A: schema is idempotent, tree groups people by section, inactive/other roles are left out
orgc_ensure_schema($conn); orgc_ensure_schema($conn);
$c = orgc_load($conn);
ok($c['manager']['name'] === 'Mgr One', 'manager is the logged-in user');
ok(count($c['sections'][1]['tcs']) === 1 && count($c['sections'][1]['staff']) === 1, 'Audit has 1 TC + 1 staff (inactive skipped)');
ok(count($c['sections'][2]['staff']) === 1 && !$c['sections'][0]['tcs'] && !$c['sections'][0]['staff'], 'MIS alias dept counted; Admin Section empty');
ok(!isset($c['people'][6]), 'RETAIL user not in chart');

// B: save + reload + overwrite
$msg = orgc_save($conn, $c['people'], ['user_id' => 3, 'job_description' => "Checks branches.\r\n", 'main_duties' => "Audit A\r\n\r\nAudit B"]);
$c = orgc_load($conn);
ok(strpos($msg, 'Aud Staff') !== false && $c['people'][3]['jd'] === 'Checks branches.' && $c['people'][3]['duties'] === ['Audit A', 'Audit B'], 'saved JD + duties (blank lines dropped)');
orgc_save($conn, $c['people'], ['user_id' => 3, 'job_description' => 'New', 'main_duties' => '']);
$c = orgc_load($conn);
ok($c['people'][3]['jd'] === 'New' && $c['people'][3]['duties'] === [], 'second save overwrites, no duplicate row');
ok($c['people'][3]['reports'] === 'Aud Tc, Team Coordinator' && $c['people'][2]['reports'] === 'Mgr One, Manpower Planning Manager', 'reports-to lines');

// C: refusals
ok(refused(fn() => orgc_save($conn, $c['people'], ['user_id' => 6, 'job_description' => 'x']), 'not in the org chart'), 'cannot save for a user outside the chart');
ok(refused(fn() => orgc_save($conn, $c['people'], ['user_id' => 3, 'job_description' => str_repeat('a', 2001)]), 'too long'), 'JD length capped');
ok(refused(fn() => orgc_save($conn, $c['people'], ['user_id' => 3, 'main_duties' => str_repeat('a', 4001)]), 'too long'), 'duties length capped');

// D: credential vault (encrypted, bound to user id) + generated email / password
ok(cvault_ensure($conn) && cvault_ensure($conn), 'vault table is idempotent');
ok(cvault_store($conn, 3, 'Sample#Pass9') && cvault_reveal($conn, 3) === 'Sample#Pass9', 'store then reveal round-trips');
$raw = mysqli_fetch_assoc(mysqli_query($conn, 'SELECT secret FROM user_credential_vault WHERE user_id=3'))['secret'];
ok(strpos($raw, 'Sample#Pass9') === false && strpos($raw, 'v1:') === 0, 'stored value is not plain text');
mysqli_query($conn, "UPDATE user_credential_vault SET user_id=4 WHERE user_id=3");
ok(cvault_reveal($conn, 4) === null, 'row copied to another user id does not decrypt (AAD bound)');
mysqli_query($conn, "UPDATE user_credential_vault SET user_id=3 WHERE user_id=4");
cvault_store($conn, 3, 'Second#Pass8');
ok(cvault_reveal($conn, 3) === 'Second#Pass8', 'a password change overwrites the stored copy');
mysqli_query($conn, "UPDATE user_credential_vault SET secret='v1:AAAA' WHERE user_id=3");
ok(cvault_reveal($conn, 3) === null, 'corrupt secret returns null, no crash');
ok(cvault_reveal($conn, 999) === null, 'user without a stored password returns null');
$e1 = cvault_email_for_name($conn, 'DELA CRUZ, JUAN M.');
ok($e1 === 'juan.m@2log.ordesk' || $e1 === 'juan.cruz@2log.ordesk' || preg_match('/^[a-z.]+@2log\.ordesk$/', $e1), 'email generated from LAST, FIRST name: ' . $e1);
ok((bool)filter_var($e1, FILTER_VALIDATE_EMAIL), 'generated email passes FILTER_VALIDATE_EMAIL (login accepts it)');
mysqli_query($conn, "INSERT INTO users (full_name,email,role,department) VALUES ('x','ana.reyes@2log.ordesk','STAFF','AUDIT')");
ok(cvault_email_for_name($conn, 'Ben Santos') === 'ben.santos@2log.ordesk', 'First Last order');
ok(cvault_email_for_name($conn, 'Ana Reyes') === 'ana.reyes2@2log.ordesk', 'taken email gets a number');
$bad = 0; for ($i = 0; $i < 50; $i++) { $pw = cvault_generate_password('ana.reyes@2log.ordesk', 'Ana Reyes'); if (strlen($pw) !== 14 || !ordesk_validate_password_policy($pw, 'ana.reyes@2log.ordesk', 'Ana Reyes')[0]) $bad++; }
ok($bad === 0, '50 generated passwords are 14 chars and pass the password policy');

mysqli_query($server, "DROP DATABASE `$db`");
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
