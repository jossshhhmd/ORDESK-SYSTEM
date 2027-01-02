<?php
// Online department = HR access profile (John 2026-12-29). GET-only; run: php tasks/online-department/check.php
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__, 2);

if (isset($argv[1])) { // child: one fake session per process (access.php normalises the role at include time)
    [, $what, $role, $dept] = $argv;
    session_start();
    $_SESSION = ['user_id' => (int)getenv($role === 'ADMIN' ? 'CHECK_ADMIN' : 'CHECK_USER'), 'role' => $role, 'department' => $dept, 'branch' => '', 'full_name' => 'Check', 'email' => 'check@example.invalid'];
    if (getenv('CHECK_ACTING')) { $_SESSION['ordesk_admin_actor'] = ['user_id' => (int)getenv('CHECK_ADMIN'), 'role' => 'ADMIN', 'department' => 'MIS', 'full_name' => 'Admin']; $_SESSION['ordesk_admin_mode'] = 'ACCESS'; }
    $_SERVER += ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'localhost'];
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/monitoring_system/' . ($what === 'access' || $what === 'own' ? 'dashboard.php' : $what);
    chdir($root);
    [$what, $query] = explode('?', $what . '?'); parse_str($query, $_GET);
    if ($what !== 'access' && $what !== 'own') { require $root . '/' . $what; exit; }
    require $root . '/config/database.php';
    require $root . '/helpers/access.php';
    require $root . '/helpers/log_approvals.php';
    if ($what === 'own') { // what this session gets of one LOG, LGT and Admin Ticket
        require $root . '/helpers/ceo_approvals.php';
        require $root . '/helpers/admin_tickets.php';
        $id = json_decode(getenv('CHECK_IDS'), true);
        $a = loa_actor(); $c = ca_actor(); $x = adt_actor();
        $l = loa_get($conn, $id['loa']); $g = ca_get($conn, $id['ca']); $k = adt_get($conn, $id['adt']);
        $has = fn($rows, $i) => in_array($i, array_map('intval', array_column($rows, 'id')), true);
        $cancel = function ($fn, $actor, $i) use ($conn) { try { $fn($conn, $actor, $i); return 'cancelled'; } catch (InvalidArgumentException $e) { return 'refused'; } };
        $mine = loa_is_requester_section($l, $a);
        echo json_encode([
            'loa' => [loa_can_view($l, $a), $mine, $has(loa_list($conn, $a, ['status' => '']), $id['loa'])],
            'ca' => [ca_can_view($g, $c), ca_is_requester_section($g, $c), $has(ca_list($conn, $c, ['status' => '']), $id['ca'])],
            'adt' => [adt_can_view($k, $x), adt_can_cancel($k, $x), $has(adt_list($conn, $x, 'mine'), $id['adt'])],
            'counts' => [loa_counts($conn, $a)['PENDING'], ca_counts($conn, $c)['PENDING'], adt_counts($conn, $x)['mine']],
            // only attempted when the gate already says no, so a passing run writes nothing
            'cancel' => $mine ? [] : [$cancel('loa_cancel', $a, $id['loa']), $cancel('ca_cancel', $c, $id['ca'])],
            'team' => apf_team_manager($a) && $has(loa_team_list($conn, '', 0, 1), $id['loa']),
        ]);
        exit;
    }
    $can = [];
    foreach (array_keys(ordesk_module_catalog()) as $k) if (ordesk_can_access_module($k)) $can[] = $k;
    require $root . '/helpers/ceo_approvals.php';
    echo json_encode(['types' => [loa_request_type_groups($_SESSION['department']), function_exists('ca_request_type_groups') ? ca_request_type_groups($_SESSION['department']) : null], 'role' => $_SESSION['role'], 'can' => $can, 'defaults' => ordesk_role_default_modules($role, $dept),
        'filing' => [loa_actor()['department'], ca_actor()['department']],
        'groups' => ordesk_department_groups(), 'group' => loa_group_of($dept)]);
    exit;
}

// temp STAFF/ONLINE account + one MIS ticket, both removed on exit
require $root . '/config/database.php';
mysqli_query($conn, "INSERT INTO users (full_name,email,password,role,department,status) VALUES ('Check Online','check-online@example.invalid','!','STAFF','ONLINE','ACTIVE')");
$tmpUser = mysqli_insert_id($conn);
mysqli_query($conn, "INSERT INTO mis_tickets (ticket_no,category,title,request_branch) VALUES ('CHK-ONLINE-1','OTHER','ZZ online check ticket','ONLINE')");
$tmpTicket = mysqli_insert_id($conn);
register_shutdown_function(function () use ($conn, $tmpUser, $tmpTicket) {
    mysqli_query($conn, 'DELETE FROM users WHERE id=' . (int)$tmpUser);
    mysqli_query($conn, 'DELETE FROM mis_tickets WHERE id=' . (int)$tmpTicket);
});
// real local ids: the session guard rejects unknown users. HR account = no custom module rows.
putenv('CHECK_USER=' . $tmpUser);
foreach (['CHECK_ADMIN' => 'ADMIN'] as $env => $r) {
    $row = mysqli_fetch_row(mysqli_query($conn, "SELECT id FROM users WHERE role='$r' AND status='ACTIVE' ORDER BY id LIMIT 1"));
    putenv($env . '=' . ($row[0] ?? 0));
}

$fail = 0;
function t($name, $ok) { global $fail; if (!$ok) $fail++; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; }
function run($what, $role, $dept) {
    return (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($what) . ' ' . escapeshellarg($role) . ' ' . escapeshellarg($dept) . ' 2>&1');
}
$access = fn($role, $dept) => json_decode(run('access', $role, $dept), true) ?: [];

foreach (['STAFF', 'MANAGER', 'TC'] as $role) {
    $on = $access($role, 'ONLINE'); $hr = $access($role, 'HR');
    t("$role ONLINE: same modules as HR", ($on['role'] ?? '') === 'HR' && $on['can'] === ($hr['can'] ?? null) && $on['defaults'] === $hr['defaults']);
}
$on = $access('STAFF', 'ONLINE');
t('ONLINE is a department with no section; own LOG/LGT group', ($on['groups']['ONLINE'] ?? null) === ['ONLINE'] && $on['group'] === 'ONLINE');
t('Online Marketing section keeps its own (non-HR) role', ($access('STAFF', 'CREATIVE MARKETING / ONLINE')['role'] ?? '') === 'STAFF');

preg_match('~function normalizeUserFields\(.*?\n}~s', file_get_contents($root . '/users.php'), $m);
eval($m[0]);
t('saving STAFF/ONLINE keeps role and department', array_slice(normalizeUserFields('STAFF', 'ONLINE', '', ''), 0, 2) === ['STAFF', 'ONLINE']);

$mis = run('mis_ticketing.php?mode=new', 'STAFF', 'ONLINE');
t('MIS ticket is filed under ONLINE', str_contains($mis, 'value="ONLINE" disabled') && !preg_match('~Warning:|Fatal error~', $mis));
$dash = run('dashboard.php', 'STAFF', 'ONLINE');
t('dashboard says Online, not HR', str_contains($dash, 'Online tickets still open') && !str_contains($dash, 'HR tickets still open') && !preg_match('~Warning:|Fatal error~', $dash));
t('HR dashboard unchanged', str_contains(run('dashboard.php', 'HR', 'HR'), 'HR tickets still open'));

$users = run('users.php', 'ADMIN', 'MIS');
t('User Control renders with Marketing / Creatives + Online', str_contains($users, '"ONLINE":["ONLINE"]') && str_contains($users, 'MARKETING / CREATIVES') && !preg_match('~Fatal error~', $users));
preg_match_all('~<script>(.*?)</script>~s', $users, $js);
$tmp = tempnam(sys_get_temp_dir(), 'js') . '.js';
file_put_contents($tmp, implode("\n;\n", $js[1]));
exec('node --check ' . escapeshellarg($tmp) . ' 2>&1', $o, $code);
t('User Control inline JS parses', $code === 0);
unlink($tmp);

putenv('CHECK_ACTING=1');
$act = $access('STAFF', 'ONLINE');
putenv('CHECK_ACTING');
t('System Admin acting as Online: same modules', ($act['role'] ?? '') === 'HR' && $act['can'] === $on['can']);
t('request types same as HR', !empty($on['types'][0]) && $on['types'] === $access('STAFF', 'HR')['types']);

foreach (['log_approvals.php?mode=new', 'ceo_approvals.php?mode=new', 'admin_tickets.php?mode=new&type=booking'] as $page) {
    $html = run($page, 'STAFF', 'ONLINE');
    t("$page opens for Online", strlen($html) > 5000 && str_contains($html, '<form') && !preg_match('~Warning:|Fatal error|403 Forbidden|Access Denied~i', $html) && str_contains($html, 'value="ONLINE"'));
}
foreach (['log_approvals.php?mode=new', 'ceo_approvals.php?mode=new', 'admin_tickets.php?mode=new&type=booking'] as $page) {
    $html = run($page, 'STAFF', 'PRODUCTION SW');
    t("$page opens for Production SW staff", strlen($html) > 5000 && str_contains($html, '<form') && !preg_match('~Warning:|Fatal error|403 Forbidden|Access Denied~i', $html));
}
t('Online sees its MIS ticket',str_contains(run('mis_ticketing.php', 'STAFF', 'ONLINE'), 'ZZ online check ticket'));
// Production SW / Production / SW Stock Management: STAFF only (John 2026-12-29)
$hr = $access('STAFF', 'HR');
foreach (['PRODUCTION SW', 'PRODUCTION', 'SW STOCK MANAGEMENT'] as $dept) {
    $a = $access('STAFF', $dept);
    t("STAFF $dept: HR profile, files under own department", ($a['role'] ?? '') === 'HR' && $a['can'] === $hr['can'] && $a['defaults'] === [] && $a['filing'] === [$dept, $dept]);
    foreach (['MANAGER', 'TC'] as $role) {
        $m = $access($role, $dept);
        t("$role $dept unchanged", ($m['role'] ?? '') === $role && !empty($m['defaults']));
    }
}
foreach ([['STOCK_CONTROL', 'STOCK MANAGEMENT'], ['STAFF', 'STOCK MANAGEMENT'], ['STAFF', 'INVENTORY MANAGEMENT']] as [$role, $dept]) {
    t("$role $dept untouched", ($access($role, $dept)['role'] ?? '') === $role);
}
putenv('CHECK_ACTING=1');
$act = $access('STAFF', 'PRODUCTION SW');
putenv('CHECK_ACTING');
t('System Admin acting as Production SW staff: HR profile', ($act['role'] ?? '') === 'HR' && $act['can'] === $hr['can']);
// denied = 403 page, or a redirect that prints nothing in CLI
$denied = fn($html) => trim($html) === '' || (!str_contains($html, 'Fatal error') && (bool)preg_match('~403|Access Denied|not part of the HR role~i', $html));
foreach (['reports.php', 'activity_logs.php', 'charges_monitoring.php', 'accounting_payments.php', 'accounting_cash_advances.php', 'monthly_supplies.php'] as $page) {
    $html = run($page, 'STAFF', 'PRODUCTION SW');
    t("$page denied for Production SW staff", $denied($html));
}
t('control: accounting_payments opens for a Production SW Manager', !$denied(run('accounting_payments.php', 'MANAGER', 'PRODUCTION SW')));
mysqli_query($conn, "INSERT INTO mis_tickets (ticket_no,category,title,request_branch,created_by) VALUES ('CHK-PROD-1','OTHER','ZZ prod check ticket','PRODUCTION SW'," . (int)$tmpUser . ")");
$tmpProd = mysqli_insert_id($conn);
register_shutdown_function(fn() => mysqli_query($conn, 'DELETE FROM mis_tickets WHERE id=' . (int)$tmpProd));
$mis = run('mis_ticketing.php', 'STAFF', 'PRODUCTION SW');
t('Production SW staff sees own MIS ticket, not Online', str_contains($mis, 'ZZ prod check ticket') && !str_contains($mis, 'ZZ online check ticket'));
$dash = run('dashboard.php', 'STAFF', 'PRODUCTION SW');
t('dashboard says Production SW and counts own tickets', str_contains($dash, 'Production SW HOME') && str_contains($dash, 'Your tickets still open') && !preg_match('~Warning:|Fatal error~', $dash));
$users = run('users.php', 'ADMIN', 'MIS');
preg_match_all('~<script>(.*?)</script>~s', $users, $js);
t('User Control JS knows the departments', str_contains(implode('', $js[1]), '"SW STOCK MANAGEMENT"];'));

putenv('CHECK_USER=' . (int)(mysqli_fetch_row(mysqli_query($conn, "SELECT id FROM users WHERE role='HR' AND status='ACTIVE' LIMIT 1"))[0] ?? 0));
// own only (John 2026-12-29): a coworker's MIS ticket in the same department is hidden and cannot be opened or cancelled
mysqli_query($conn, "INSERT INTO mis_tickets (ticket_no,category,title,request_branch,created_by) VALUES ('CHK-PROD-2','OTHER','ZZ coworker ticket','PRODUCTION SW'," . ((int)$tmpUser + 100000) . ")");
$other = mysqli_insert_id($conn);
register_shutdown_function(fn() => mysqli_query($conn, 'DELETE FROM mis_tickets WHERE id=' . (int)$other));
t('coworker MIS ticket not listed', !str_contains(run('mis_ticketing.php', 'STAFF', 'PRODUCTION SW'), 'ZZ coworker ticket'));
t('coworker MIS ticket not opened', !str_contains(run('mis_ticketing.php?mode=view&id=' . $other, 'STAFF', 'PRODUCTION SW'), 'ZZ coworker ticket'));
require_once $root . '/helpers/mis_ticketing.php';
$me = ['id' => (int)$tmpUser, 'email' => 'check@example.invalid', 'role' => 'HR', 'branch' => 'PRODUCTION SW', 'is_mis' => false, 'is_branch' => true, 'own' => true];
try { mt_cancel($conn, $me, $other); $why = 'cancelled'; } catch (InvalidArgumentException $e) { $why = $e->getMessage(); }
t('coworker MIS ticket cannot be cancelled', $why === 'Ticket not found.');
t('HR does not see it', !str_contains(run('mis_ticketing.php', 'HR', 'HR'), 'ZZ online check ticket'));

// own requests only: staff A and B of one department, all three tickets are B's
mysqli_query($conn, "SET SESSION sql_mode=''");
$made = [];
$ins = function ($table, $sql) use ($conn, &$made) { mysqli_query($conn, "INSERT INTO $table $sql"); $made[] = [$table, $i = (int)mysqli_insert_id($conn)]; return $i; };
register_shutdown_function(function () use ($conn, &$made) { foreach ($made as [$t, $i]) mysqli_query($conn, "DELETE FROM $t WHERE id=$i"); });
$user = fn($n) => $ins('users', "(full_name,email,password,role,department,status) VALUES ('Check $n','check-$n@example.invalid','!','STAFF','PRODUCTION SW','ACTIVE')");
$ua = $user('a'); $ub = $user('b');
$row = "(approval_no,requester_id,requester_name,requester_department,status,description) VALUES ";
$ids = ['loa' => $ins('log_approvals', $row . "('LOG-990001',$ub,'Check b','PRODUCTION SW','PENDING','check')"),
    'ca' => $ins('ceo_approvals', $row . "('CEO-990002',$ub,'Check b','PRODUCTION SW','PENDING','check')"),
    'adt' => $ins('admin_tickets', "(ticket_no,ticket_type,status,requester_id,requester_name,requester_type,requester_department) VALUES ('CHK-ADT-990003','APPROVAL','PENDING_ADMIN',$ub,'Check b','HO','PRODUCTION SW')")];
putenv('CHECK_IDS=' . json_encode($ids));
$as = function ($uid, $role = 'STAFF', $dept = 'PRODUCTION SW') { putenv('CHECK_USER=' . $uid); $out = run('own', $role, $dept); $j = json_decode($out, true); if (!$j) echo $out . "\n"; return $j ?: []; };
$no = [false, false, false]; $yes = [true, true, true];
$A = $as($ua); $B = $as($ub);
foreach (['loa' => 'LOG', 'ca' => 'LGT', 'adt' => 'Admin Ticket'] as $k => $label) {
    t("A cannot view/cancel/list B's $label", ($A[$k] ?? null) === $no);
    t("B can view/cancel/list own $label", ($B[$k] ?? null) === $yes);
}
t('cancel call refused for A', ($A['cancel'] ?? null) === ['refused', 'refused']);
t('counts are own only', ($A['counts'] ?? null) === [0, 0, 0] && ($B['counts'] ?? null) === [1, 1, 1]);
putenv('CHECK_ACTING=1'); $actA = $as($ua); putenv('CHECK_ACTING');
t('System Admin acting as A: same', [$actA['loa'] ?? 0, $actA['ca'] ?? 0, $actA['adt'] ?? 0] === [$no, $no, $no]);
foreach (['MANAGER', 'TC'] as $role) {
    $m = $as($tmpUser, $role);
    t("$role still sees B's three", [$m['loa'] ?? 0, $m['ca'] ?? 0, $m['adt'] ?? 0] === [$yes, $yes, $yes]);
}
$imm = $as($tmpUser, 'MANAGER', 'INVENTORY MANAGEMENT');
t('Inventory Manager keeps B\'s LOG in Team Requests', !empty($imm['team']));
t('Inventory Manager is view only (server refuses cancel)', ($imm['cancel'] ?? null) === ['refused', 'refused']);
foreach (['log_approval_file.php' => 'loa', 'ceo_approval_file.php' => 'ca'] as $page => $k) {
    putenv('CHECK_USER=' . $ua); $fa = run("$page?id={$ids[$k]}", 'STAFF', 'PRODUCTION SW');
    putenv('CHECK_USER=' . $ub); $fb = run("$page?id={$ids[$k]}", 'STAFF', 'PRODUCTION SW');
    t("$page refuses A, not B", str_contains($fa, 'does not have access') && !str_contains($fb, 'does not have access'));
}
// bell: RETURNED / FOR_REVISION news goes to the owner only
mysqli_query($conn, "UPDATE log_approvals SET status='RETURNED',updated_at=NOW() WHERE id={$ids['loa']}");
mysqli_query($conn, "UPDATE ceo_approvals SET status='RETURNED',updated_at=NOW() WHERE id={$ids['ca']}");
mysqli_query($conn, "UPDATE admin_tickets SET status='FOR_REVISION',updated_at=NOW() WHERE id={$ids['adt']}");
mysqli_query($conn, "UPDATE mis_tickets SET status='IN_PROGRESS',created_by=$ub,updated_at=NOW() WHERE id=" . (int)$other);
putenv('CHECK_USER=' . $ua); $na = run('notifications.php', 'STAFF', 'PRODUCTION SW');
putenv('CHECK_USER=' . $ub); $nb = run('notifications.php', 'STAFF', 'PRODUCTION SW');
foreach (['LOG-990001', 'LGT-990002', 'CHK-ADT-990003', 'CHK-PROD-2'] as $no) t("$no notifies B only", str_contains($nb, $no) && !str_contains($na, $no));

echo $fail ? "$fail FAILED\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
