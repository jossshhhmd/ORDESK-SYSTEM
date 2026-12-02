<?php
/* V2.956 Accounting Calendar unit check (F). CLI only. Fixture DB ordesk_chk_accf_<random> is created and dropped here; the real DB is never opened. */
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
    return acal_actor();
}
function level(array $u) { actor($u); return ordesk_module_access_level('ACCOUNTING_CALENDAR'); }
function cnt($conn, $sql) { return (int)mysqli_fetch_row(mysqli_query($conn, $sql))[0]; }

$db = 'ordesk_chk_accf_' . bin2hex(random_bytes(4));
$admin = mysqli_connect($H, $U, $P, '', $PORT);
if (!$admin) exit("FAIL  cannot connect to MySQL\n");
$conn = null; $created = false;

try {
    mysqli_query($admin, "CREATE DATABASE `$db` CHARACTER SET utf8mb4");
    $created = true;
    $conn = mysqli_connect($H, $U, $P, $db, $PORT);
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_949_accounting_payment_tickets.sql'));
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_956_accounting_calendar.sql'));
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    mysqli_query($conn, "CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE')");
    mysqli_query($conn, "CREATE TABLE ordesk_user_module_permissions (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, module_key VARCHAR(60), access_level VARCHAR(10), granted_by INT)");
    $mk = function ($id, $role, $dept) { return ['id' => $id, 'email' => "u$id@chk.test", 'name' => "User $id", 'role' => $role, 'dept' => $dept]; };
    $accStaff = $mk(2, 'STAFF', 'ACCOUNTING'); $accMgr = $mk(3, 'MANAGER', 'ACCOUNTING'); $hr = $mk(6, 'STAFF', 'HR');
    $ceo = $mk(7, 'CEO', 'CEO'); $sysAdmin = $mk(8, 'ADMIN', 'SYSTEM ADMIN');
    foreach ([$accStaff, $accMgr, $hr, $ceo, $sysAdmin] as $u) mysqli_query($conn, "INSERT INTO users (id,full_name,email,department,role) VALUES ({$u['id']},'{$u['name']}','{$u['email']}','{$u['dept']}','{$u['role']}')");
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/accounting_calendar.php';
    if (!function_exists('ordesk_env')) { function ordesk_env($k, $d = '') { $v = getenv($k); return ($v === false || $v === '') ? $d : $v; } }
    $GLOBALS['conn'] = $conn;
    t('V2.956 migration applied (acal_ready)', acal_ready($conn) === true);
    $mgr = actor($accMgr);
    $base = ['category' => 'Other', 'frequency' => 'MONTHLY', 'rule_day' => '31', 'start_date' => '2026-01-01', 'assignee_id' => '2'];

    echo "== (1) generation ==\n";
    $mId = acal_save_task($conn, $mgr, ['title' => 'Month end'] + $base);
    acal_generate($conn, '2026-02-01', '2026-02-28');
    $febRuns = ap_rows($conn, 'SELECT due_date FROM acc_task_runs WHERE task_id=?', 'i', $mId);
    t('1 MONTHLY rule_day 31 -> exactly one Feb run on 2026-02-28', count($febRuns) === 1 && $febRuns[0]['due_date'] === '2026-02-28', json_encode($febRuns));
    acal_generate($conn, '2026-02-01', '2026-02-28');
    t('1 second acal_generate gives same count (idempotent)', cnt($conn, "SELECT COUNT(*) FROM acc_task_runs WHERE task_id=$mId") === 1);
    acal_generate($conn, '2028-02-01', '2028-02-29');
    t('1 leap Feb 2028 run lands on 2028-02-29', cnt($conn, "SELECT COUNT(*) FROM acc_task_runs WHERE task_id=$mId AND due_date='2028-02-29'") === 1);
    $dId = acal_save_task($conn, $mgr, ['title' => 'Daily cash count', 'category' => 'Daily', 'frequency' => 'DAILY', 'start_date' => '2026-03-01', 'assignee_id' => '2']);
    acal_generate($conn, '2026-03-01', '2026-03-14');
    $dow = array_map(fn($r) => (int)date('N', strtotime($r['due_date'])), ap_rows($conn, 'SELECT due_date FROM acc_task_runs WHERE task_id=?', 'i', $dId));
    t('1 DAILY generates weekdays only (10 runs in 2026-03-01..14, none Sat/Sun)', count($dow) === 10 && max($dow) <= 5, json_encode($dow));
    $m = rejected(fn() => acal_generate($conn, '2026-01-01', '2026-03-10'));
    t('1 range > 62 days rejected', $m === 'Choose a date range of up to 62 days.', (string)$m);

    echo "== (2) done / skip ==\n";
    $oId = acal_save_task($conn, $mgr, ['title' => 'File 2551Q', 'category' => 'Tax filing', 'frequency' => 'ONCE', 'start_date' => '2026-03-10', 'assignee_id' => '2']);
    $o2 = acal_save_task($conn, $mgr, ['title' => 'Skip me', 'category' => 'Other', 'frequency' => 'ONCE', 'start_date' => '2026-03-11', 'assignee_id' => '2']);
    acal_generate($conn, '2026-03-10', '2026-03-11');
    $run1 = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT id FROM acc_task_runs WHERE task_id=$oId"))[0];
    $run2 = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT id FROM acc_task_runs WHERE task_id=$o2"))[0];
    $asg = actor($accStaff);
    acal_done($conn, $asg, $run1, 'Filed');
    $r = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM acc_task_runs WHERE id=$run1"));
    t('2 assignee Done -> DONE with done_by=2, done_at set', $r['status'] === 'DONE' && (int)$r['done_by'] === 2 && !empty($r['done_at']), json_encode($r));
    $m = rejected(fn() => acal_skip($conn, $asg, $run2, '   '));
    t('2 Skip without remark === Add a remark to skip this task.', $m === 'Add a remark to skip this task.', (string)$m);
    t('2 run still OPEN after rejected skip', mysqli_fetch_row(mysqli_query($conn, "SELECT status FROM acc_task_runs WHERE id=$run2"))[0] === 'OPEN');
    acal_skip($conn, $asg, $run2, 'Not applicable');
    t('2 Skip with remark -> SKIPPED', mysqli_fetch_row(mysqli_query($conn, "SELECT status FROM acc_task_runs WHERE id=$run2"))[0] === 'SKIPPED');
    $m = rejected(fn() => acal_done($conn, $asg, $run1, ''));
    t('2 re-Done of DONE run rejected (This task was already updated.)', $m === 'This task was already updated.', (string)$m);
    $m = rejected(fn() => acal_done($conn, actor($ceo), $run1, ''));
    t('2 CEO cannot Done (You cannot update this task.)', $m === 'You cannot update this task.', (string)$m);

    echo "== (3) access ==\n";
    t('3 Accounting manager MANAGE', level($accMgr) === 'MANAGE');
    t('3 Accounting staff MANAGE (module open, edit blocked below)', level($accStaff) === 'MANAGE');
    t('3 System Admin MANAGE', level($sysAdmin) === 'MANAGE');
    t('3 CEO VIEW', level($ceo) === 'VIEW');
    mysqli_query($conn, "INSERT INTO ordesk_user_module_permissions (user_id,module_key,access_level,granted_by) VALUES (6,'ACCOUNTING_CALENDAR','MANAGE',1)");
    t('3 non-Accounting staff NONE even with a custom MANAGE grant row', level($hr) === 'NONE', level($hr));
    foreach ([['HR staff', $hr], ['Accounting staff', $accStaff]] as [$lbl, $u]) {
        $m = rejected(fn() => acal_save_task($conn, actor($u), ['title' => 'Nope'] + $base));
        t("3 $lbl template edit === Only the Accounting manager can manage tasks.", $m === 'Only the Accounting manager can manage tasks.', (string)$m);
    }
    $fut = date('Y-m-d', strtotime('+5 days'));
    $fId = acal_save_task($conn, $mgr, ['title' => 'Future', 'category' => 'Other', 'frequency' => 'ONCE', 'start_date' => $fut, 'assignee_id' => '2']);
    acal_generate($conn, acal_today(), date('Y-m-d', strtotime('+10 days')));
    $fRun = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT id FROM acc_task_runs WHERE task_id=$fId"))[0];
    acal_done($conn, $mgr, $fRun, 'Early');
    acal_save_task($conn, $mgr, ['id' => $fId, 'title' => 'Future renamed', 'category' => 'Other', 'frequency' => 'ONCE', 'start_date' => $fut, 'assignee_id' => '2']);
    $r = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM acc_task_runs WHERE id=$fRun"));
    t('3 editing a template leaves DONE run untouched', $r && $r['status'] === 'DONE' && (int)$r['done_by'] === 3 && $r['remarks'] === 'Early', json_encode($r));
} catch (Throwable $e) {
    t('check script ran without exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if ($created) mysqli_query($admin, "DROP DATABASE `$db`");
    $left = mysqli_query($admin, "SHOW DATABASES LIKE '$db'");
    echo ($left && mysqli_num_rows($left) === 0 ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n");
}
echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
