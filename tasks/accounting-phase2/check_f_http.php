<?php
/* V2.956 Accounting Calendar - HTTP end-to-end check (CLI only). Private php -S server (port 8126) against a fixture DB cloned
   (schema only) from monitoring_system, fake sessions via charges-billing-flow/http_prepend.php. Server is killed and the fixture dropped. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8126;
$db = 'ordesk_chk_httpf_' . bin2hex(random_bytes(4));
$fail = 0; $pass = 0; $proc = null; $created = false;
function ok($c, $l) { global $fail, $pass; if ($c) { $pass++; echo "PASS  $l\n"; } else { $fail++; echo "FAIL  $l\n"; } }
$phpErr = [];
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_956_accounting_calendar.sql'));
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    $users = ['acc' => [2, 'Acct Staff', 'STAFF', 'ACCOUNTING'], 'mgr' => [3, 'Acct Manager', 'MANAGER', 'ACCOUNTING'], 'hr' => [6, 'Plain Staff', 'STAFF', 'HR'],
              'ceo' => [7, 'The CEO', 'CEO', 'CEO'], 'adm' => [8, 'Sys Admin', 'ADMIN', 'SYSTEM ADMIN']];
    $U = [];
    foreach ($users as $k => [$id, $n, $role, $dept]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'$n','u$id@test.local','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => "u$id@test.local", 'full_name' => $n, 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);

    $req = function ($who, $path, $post = null) use (&$U, $port, &$phpErr) {
        $o = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => "X-Test-User: " . json_encode($U[$who]) . "\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($post !== null) { $o['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $o['http']['content'] = http_build_query($post + ['csrf_token' => 'testcsrf']); }
        $body = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $body, $m)) $phpErr[] = "$who $path: " . substr($body, strpos($body, $m[0]), 160);
        return [$code, $body];
    };
    $q = function ($sql) use ($conn) { return mysqli_fetch_assoc(mysqli_query($conn, $sql)); };
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    $t = fn($title, $assignee) => ['action' => 'save_task', 'view' => 'tasks', 'title' => $title, 'category' => 'Other', 'frequency' => 'ONCE', 'start_date' => $today, 'assignee_id' => $assignee];

    echo "== Accounting manager ==\n";
    [$c1, $b1] = $req('mgr', 'accounting_calendar.php');
    ok($c1 === 200 && strpos($b1, 'Checklist') !== false && strpos($b1, 'view=tasks') !== false, "mgr checklist 200 with Tasks tab (HTTP $c1)");
    [$c2, $b2] = $req('mgr', 'accounting_calendar.php?view=month');
    ok($c2 === 200 && strpos($b2, 'acal-grid') !== false, "mgr Month tab 200 (HTTP $c2)");
    [$c3, $b3] = $req('mgr', 'accounting_calendar.php?view=tasks');
    ok($c3 === 200 && strpos($b3, 'Add task') !== false, "mgr Tasks tab 200 with Add task (HTTP $c3)");
    $req('mgr', 'accounting_calendar.php?view=tasks&edit=new');
    [$cp] = $req('mgr', 'accounting_calendar.php', $t('E2E No Csrf', 2) + ['csrf_token' => '']);
    ok(!$q("SELECT id FROM acc_tasks WHERE title='E2E No Csrf'"), "mgr POST without a valid CSRF token creates nothing (HTTP $cp)");
    [$cp] = $req('mgr', 'accounting_calendar.php', $t('E2E Task One', 2));
    ok($cp === 302 && $q("SELECT id FROM acc_tasks WHERE title='E2E Task One' AND assignee_id=2 AND created_by=3"), "mgr creates task via POST with CSRF (HTTP $cp)");
    $req('mgr', 'accounting_calendar.php', $t('E2E Skip Task', 2));
    $req('mgr', 'accounting_calendar.php', $t('E2E Open Task', 2));
    [, $bl] = $req('mgr', 'accounting_calendar.php');
    ok(strpos($bl, 'E2E Task One') !== false && strpos($bl, 'value="done"') !== false && strpos($bl, 'value="skip"') !== false, 'mgr checklist lists the new task with Done/Skip controls');
    $r1 = $q("SELECT id FROM acc_task_runs r WHERE task_id=(SELECT id FROM acc_tasks WHERE title='E2E Task One')")['id'] ?? 0;
    $r2 = $q("SELECT id FROM acc_task_runs r WHERE task_id=(SELECT id FROM acc_tasks WHERE title='E2E Skip Task')")['id'] ?? 0;
    ok($r1 && $r2, 'runs generated when the page opens');
    $req('mgr', 'accounting_calendar.php', ['action' => 'skip', 'run_id' => $r2, 'view' => 'checklist', 'remarks' => '']);
    ok($q("SELECT status FROM acc_task_runs WHERE id=$r2")['status'] === 'OPEN', 'mgr Skip without remark stays OPEN');
    [, $be] = $req('mgr', 'accounting_calendar.php');
    ok(strpos($be, 'Add a remark to skip this task.') !== false, 'mgr sees "Add a remark to skip this task."');
    $req('mgr', 'accounting_calendar.php', ['action' => 'skip', 'run_id' => $r2, 'view' => 'checklist', 'remarks' => 'Not needed']);
    ok($q("SELECT status FROM acc_task_runs WHERE id=$r2")['status'] === 'SKIPPED', 'mgr Skip with remark -> SKIPPED');

    echo "== Accounting staff ==\n";
    [$c4, $b4] = $req('acc', 'accounting_calendar.php');
    ok($c4 === 200 && strpos($b4, 'view=tasks') === false && strpos($b4, 'Add task') === false, "acc staff 200, no Tasks tab (HTTP $c4)");
    $req('acc', 'accounting_calendar.php?view=tasks');
    [, $b5] = $req('acc', 'accounting_calendar.php?view=tasks');
    ok(strpos($b5, 'Add task') === false && strpos($b5, 'Task schedule') === false, 'acc staff ?view=tasks falls back to the checklist');
    $req('acc', 'accounting_calendar.php', $t('E2E Staff Task', 2));
    ok(!$q("SELECT id FROM acc_tasks WHERE title='E2E Staff Task'"), 'acc staff cannot create a task');
    [, $e5] = $req('acc', 'accounting_calendar.php'); // first GET after the POST carries the flash
    ok(strpos($e5, 'Only the Accounting manager can manage tasks.') !== false, 'acc staff sees the manager-only message');
    ok(strpos($b4, 'value="done"') !== false, 'acc staff (assignee) sees Done/Skip on an open task');
    $req('acc', 'accounting_calendar.php', ['action' => 'done', 'run_id' => $r1, 'view' => 'checklist', 'remarks' => 'ok']);
    $r = $q("SELECT status,done_by FROM acc_task_runs WHERE id=$r1");
    ok($r['status'] === 'DONE' && (int)$r['done_by'] === 2, 'acc staff Done via POST -> DONE, done_by 2');
    [$nc, $nb] = $req('acc', 'live_notifications.php?modules=ACCOUNTING_CAL');
    $calItems = function ($body) { return array_values(array_filter((array)(json_decode($body, true)['snapshot']['items'] ?? []), fn($i) => ($i['module'] ?? '') === 'ACCOUNTING_CAL')); };
    $ni = $calItems($nb);
    ok($nc === 200 && $ni && strpos(json_encode($ni), 'due today') !== false && ($ni[0]['kind'] ?? '') === 'CAL_TODAY', 'bell: assignee gets due-today item, module ACCOUNTING_CAL (items ' . count($ni) . ')');
    [, $bsb] = $req('acc', 'accounting_calendar.php');
    ok(preg_match('#<a href="accounting_calendar.php"[^>]*>\s*(<span class="nav-left">.*?)?Calendar#s', $bsb) === 1, 'sidebar has "Calendar" for Accounting');

    echo "== Plain staff ==\n";
    [$c6] = $req('hr', 'accounting_calendar.php');
    ok($c6 === 403, "non-Accounting staff -> 403 (HTTP $c6)");
    [, $nh] = $req('hr', 'live_notifications.php?modules=ACCOUNTING_CAL');
    ok(!$calItems($nh),'bell: non-Accounting staff gets no ACCOUNTING_CAL item');
    [$cs, $bs] = $req('hr', 'charges_monitoring.php?view=entry&type=LOST_PRODUCT');
    ok($cs === 200 && strpos($bs, 'nav-text') !== false && strpos($bs, 'accounting_calendar.php') === false, "sidebar has no Calendar link for plain staff (page HTTP $cs)");

    echo "== CEO ==\n";
    [$c7, $b7] = $req('ceo', 'accounting_calendar.php');
    ok($c7 === 200 && strpos($b7, 'E2E Open Task') !== false, "CEO 200 sees open tasks (HTTP $c7)");
    ok(strpos($b7, 'value="done"') === false && strpos($b7, 'value="skip"') === false && strpos($b7, 'Add task') === false && strpos($b7, 'view=tasks') === false, 'CEO read only: no Done/Skip/Add/Tasks controls');
    $r3 = (int)($q("SELECT id FROM acc_task_runs WHERE task_id=(SELECT id FROM acc_tasks WHERE title='E2E Open Task')")['id'] ?? 0);
    $req('ceo', 'accounting_calendar.php', ['action' => 'done', 'run_id' => $r3, 'view' => 'checklist', 'remarks' => '']);
    ok($r3 && $q("SELECT status FROM acc_task_runs WHERE id=$r3")['status'] === 'OPEN', 'CEO Done POST rejected');
    $req('ceo', 'accounting_calendar.php', $t('E2E Ceo Task', 2));
    ok(!$q("SELECT id FROM acc_tasks WHERE title='E2E Ceo Task'"), 'CEO cannot create a task');

    echo "== Admin ==\n";
    [$c8, $b8] = $req('adm', 'accounting_calendar.php');
    ok($c8 === 200 && strpos($b8, 'value="done"') !== false && strpos($b8, 'view=tasks') !== false, "admin 200 with Done/Skip + Tasks tab (HTTP $c8)");
    [$c9, $b9] = $req('adm', 'accounting_calendar.php?view=tasks');
    ok($c9 === 200 && strpos($b9, 'Add task') !== false, "admin Tasks tab 200 with Add task (HTTP $c9)");

    ok(!$phpErr, 'no PHP warnings/notices/fatals in any response' . ($phpErr ? ': ' . implode(' | ', array_slice($phpErr, 0, 3)) : ''));
} catch (Throwable $e) {
    ok(false, 'check script ran without exception: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE `$db`\"");
    $left = shell_exec("\"$bin/mysql.exe\" -uroot -N -e \"SHOW DATABASES LIKE '$db'\"");
    echo trim((string)$left) === '' ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n";
}
echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
