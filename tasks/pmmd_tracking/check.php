<?php
/* PMMD Tracking check (SPEC "Acceptance criteria", 3 scenarios). CLI only.
   Creates fixture DBs ordesk_chk_pmmd_<rand> (+ _bare) and drops them in finally. Pages (pmmd_*.php, sidebar.php) run in a child
   PHP process with ORDESK_DB_NAME pointing at the fixture, so the real DB and real users' prefs are never opened. */
$root = dirname(__DIR__, 2);
$H = getenv('ORDESK_DB_HOST') ?: 'localhost';
$U = getenv('ORDESK_DB_USER') ?: 'root';
$P = getenv('ORDESK_DB_PASS') ?: '';
$PORT = (int)(getenv('ORDESK_DB_PORT') ?: 3306);

/* ---------- worker: run one page as the given session ---------- */
if (getenv('CHK_JOB') !== false) {
    $job = json_decode(getenv('CHK_JOB'), true);
    chdir($root);
    require_once $root . '/helpers/bootstrap.php';
    if (ordesk_env('ORDESK_DB_NAME', '') !== $job['db'] || strpos($job['db'], 'ordesk_chk_pmmd_') !== 0) { echo 'ABORT: not the fixture DB'; exit(3); }
    session_name('ORDESKSESSID'); @session_start();
    $_SESSION = $job['session'];
    $_GET = $job['get']; $_POST = $job['post']; $_REQUEST = $_GET + $_POST;
    $_SERVER['REQUEST_METHOD'] = $job['method'];
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/' . $job['file'];
    $_SERVER['SCRIPT_FILENAME'] = $root . '/' . $job['file'];
    $_SERVER['HTTP_HOST'] = 'localhost';
    if ($job['file'] === 'sidebar.php') { // pages load the DB themselves; sidebar is an include and redirects when it is the entry script
        require_once $root . '/config/database.php';
        $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/dashboard.php'; $_SERVER['SCRIPT_FILENAME'] = $root . '/dashboard.php';
    }
    require $root . '/' . $job['file'];
    exit;
}
if (PHP_SAPI !== 'cli') exit('CLI only');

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
function sess(array $u, array $extra = []) {
    return ['user_id' => $u['id'], 'email' => $u['email'], 'full_name' => $u['name'], 'role' => $u['role'], 'department' => $u['dept'], 'branch' => $u['branch'] ?? ''] + $extra;
}
function as_user(array $u, array $extra = []) { $_SESSION = sess($u, $extra); }
/** Runs a page in a child process; returns [stdout, exit code]. */
function run_page($db, array $u, $file, array $get = [], array $post = [], $method = 'GET') {
    global $H, $U, $P, $PORT;
    $env = array_merge(getenv(), ['ORDESK_DB_HOST' => $H, 'ORDESK_DB_USER' => $U, 'ORDESK_DB_PASS' => $P, 'ORDESK_DB_PORT' => (string)$PORT, 'ORDESK_DB_NAME' => $db,
        'CHK_JOB' => json_encode(['db' => $db, 'session' => sess($u), 'file' => $file, 'get' => $get, 'post' => $post, 'method' => $method])]);
    $p = proc_open([PHP_BINARY, "-d", "display_errors=1", "-d", "error_reporting=32767", __FILE__], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [$out . $err, proc_close($p)];
}

$admin = mysqli_connect($H, $U, $P, '', $PORT);
if (!$admin) exit("FAIL  cannot connect to MySQL\n");
$suffix = bin2hex(random_bytes(4));
$db = 'ordesk_chk_pmmd_' . $suffix; $bare = $db . '_bare';
$created = [];
$base = function ($name) use ($admin, $H, $U, $P, $PORT, &$created) {
    mysqli_query($admin, "CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created[] = $name;
    $c = mysqli_connect($H, $U, $P, $name, $PORT);
    mysqli_set_charset($c, 'utf8mb4');
    mysqli_query($c, "CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE', branch VARCHAR(30) NULL, sc_tag VARCHAR(40) NULL) COLLATE utf8mb4_unicode_ci");
    mysqli_query($c, "CREATE TABLE activity_logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, user_email VARCHAR(150) NULL, role VARCHAR(50) NULL, branch VARCHAR(50) NULL, module VARCHAR(100) NULL, action VARCHAR(100) NULL, reference_code VARCHAR(100) NULL, details TEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    mysqli_query($c, "CREATE TABLE adl_branch_assignments (branch_code VARCHAR(30) NOT NULL, adl_user_id INT NOT NULL)");
    $us = [[1, 'TC', 'PMMD', 'TC Mam'], [2, 'STAFF', 'PMMD', 'PMMD Staff'], [3, 'ADMIN', 'MIS', 'Sys Admin'], [4, 'RETAIL', 'RETAIL', 'Branch User']];
    foreach ($us as [$id, $role, $dept, $nm]) mysqli_query($c, sprintf("INSERT INTO users (id,full_name,email,department,role,branch) VALUES (%d,'%s','u%d@chk.test','%s','%s','%s')", $id, $nm, $id, $dept, $role, $role === 'RETAIL' ? 'MM1-A' : ''));
    return $c;
};
$tc = ['id' => 1, 'email' => 'u1@chk.test', 'name' => 'TC Mam', 'role' => 'TC', 'dept' => 'PMMD'];
$staff = ['id' => 2, 'email' => 'u2@chk.test', 'name' => 'PMMD Staff', 'role' => 'STAFF', 'dept' => 'PMMD'];
$sysAdmin = ['id' => 3, 'email' => 'u3@chk.test', 'name' => 'Sys Admin', 'role' => 'ADMIN', 'dept' => 'MIS'];

try {
    /* ===== S3a (first, while pmmd tables are absent): sidebar must not fatal and link sets differ ===== */
    $conn = $base($bare);
    $links = function ($html) { preg_match_all('/<a href="([^"]+)"/', $html, $m); return array_values(array_unique($m[1])); };
    [$tcSide, $c1] = run_page($bare, $tc, 'sidebar.php');
    [$stSide, $c2] = run_page($bare, $staff, 'sidebar.php');
    t('S3 sidebar renders for TC with pmmd tables absent (no fatal)', $c1 === 0 && stripos($tcSide, 'Fatal error') === false && strpos($tcSide, 'pmmd_tracking.php?tab=materials') !== false, substr(trim($tcSide), 0, 200));
    t('S3 sidebar renders for staff with pmmd tables absent (no fatal)', $c2 === 0 && stripos($stSide, 'Fatal error') === false && strpos($stSide, 'pouch_delivery.php') !== false, substr(trim($stSide), 0, 200));
    $lt = $links($tcSide); $ls = $links($stSide);
    t('S3 TC link set has Projects/Partners/Showcases/Dashboard and no Pouch links', count(array_intersect($lt, ['pmmd_tracking.php?tab=projects', 'pmmd_tracking.php?tab=partners', 'pmmd_tracking.php?tab=showcases', 'pmmd_tracking.php?tab=dashboard'])) === 4 && !in_array('pouch_delivery.php', $lt, true) && !in_array('reports.php?type=pouch', $lt, true), implode(',', $lt));
    t('S3 staff sidebar unchanged (Pouch Courier + Pouch Reports, no pmmd_tracking link)', in_array('pouch_delivery.php', $ls, true) && in_array('reports.php?type=pouch', $ls, true) && strpos($stSide, 'pmmd_tracking.php') === false, implode(',', $ls));
    mysqli_close($conn);

    /* ===== S1: guards + materials ===== */
    $conn = $base($db);
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/pmmd_tracking.php';
    $acting = ['ordesk_admin_mode' => 1, 'ordesk_admin_actor' => ['user_id' => 3, 'email' => $sysAdmin['email']]];
    as_user($tc);       t('S1 guard: PMMD TC = true', ordesk_is_pmmd_tc() === true);
    as_user($staff);    t('S1 guard: PMMD staff = false', ordesk_is_pmmd_tc() === false);
    as_user($sysAdmin); t('S1 guard: System Admin direct = false', ordesk_is_pmmd_tc() === false);
    as_user($tc, $acting); t('S1 guard: System Admin acting as TC = true', ordesk_is_pmmd_tc() === true);

    as_user($tc);
    pmmd_ensure_schema($conn); pmmd_ensure_schema($conn);
    t('S1 schema ready (ensure twice is safe)', pmmd_schema_ready($conn));
    $loc = pmmd_location_save($conn, 0, 'Warehouse');
    $mid = pmmd_material_save($conn, 0, ['item_name' => 'Masking tape', 'brand' => '3M', 'qty' => '5', 'min_qty' => '3', 'move_date' => '2026-11-02']);
    $mat = fn() => pmmd_material($conn, $mid);
    $low = fn() => (int)$mat()['current_qty'] <= (int)$mat()['min_qty'];
    t('S1 new item qty 5, not low stock', (int)$mat()['current_qty'] === 5 && $low() === false);
    pmmd_stock_out($conn, $mid, 3, '2026-11-05', $loc, 2, '', 'used');
    t('S1 use 3 -> current 2', (int)$mat()['current_qty'] === 2, (string)$mat()['current_qty']);
    t('S1 low-stock true (2 <= min 3)', $low() === true);
    $msg = rejected(fn() => pmmd_stock_out($conn, $mid, 5, '2026-11-06', $loc, 2, '', ''));
    t('S1 use 5 rejected with "Only 2 left in stock."', $msg === 'Only 2 left in stock.', (string)$msg);
    t('S1 stock stays 2 after rejection', (int)$mat()['current_qty'] === 2);
    t('S1 ledger has IN + OUT only (rejected move not stored)', count(pmmd_moves($conn, $mid)) === 2);
    $zid = pmmd_material_save($conn, 0, ['item_name' => 'Zero min item', 'qty' => '0', 'move_date' => '2026-11-02']);
    t('S1 default minimum 3 = low stock at qty 0', (int)pmmd_material($conn, $zid)['min_qty'] === 3 && in_array($zid, array_map('intval', array_column(pmmd_materials($conn, '', false, 0, '', 'low'), 'id')), true));
    $partnerId = pmmd_partner_save($conn, 0, ['name' => 'Acme Builders', 'partner_type' => 'BOTH', 'bank_account' => 'BDO-1234-5678-SECRET']);
    pmmd_partner_save($conn, $partnerId, ['name' => 'Acme Builders', 'partner_type' => 'BOTH', 'bank_account' => 'BPI-9999-0000-NEWSECRET']);
    $logs = ap_rows($conn, "SELECT action, reference_code, details FROM activity_logs WHERE module='PMMD_TRACKING'");
    $acts = array_column($logs, 'action');
    t('S1 activity_logs rows module PMMD_TRACKING for create + stock usage', in_array('CREATE', $acts, true) && in_array('USAGE', $acts, true) && in_array('MATERIAL:' . $mid, array_column($logs, 'reference_code'), true), implode(',', $acts));
    $all = json_encode($logs);
    t('S1 bank_account never logged in plain text (create and update)', strpos($all, 'SECRET') === false && strpos($all, 'BDO-1234') === false && strpos($all, 'BPI-9999') === false);
    t('S1 partner update logs "bank_account: changed"', strpos($all, 'bank_account: changed') !== false);

    /* ===== S2: partner + project + invoice, report, export, showcase ===== */
    $supId = pmmd_partner_save($conn, 0, ['name' => 'Glass Supplier', 'partner_type' => 'SUPPLIER']);
    $pid = pmmd_project_save($conn, 0, ['name' => 'Branch Renovation', 'contractor_id' => $partnerId, 'supplier_ids' => [$supId]]);
    t('S2 project saved with contractor + supplier', ($p = pmmd_project($conn, $pid)) && (int)$p['contractor_id'] === $partnerId && $p['supplier_ids'] === [$supId]);
    t('S2 invoice without amount rejected', strpos((string)rejected(fn() => pmmd_file_add($conn, 'PROJECT', $pid, 'INVOICE', ['doc_date' => '2026-11-15'], null)), 'amount') !== false);
    // shortcut: a real upload needs php-cgi multipart (move_uploaded_file); rows are inserted directly, upload path not exercised here.
    mysqli_query($conn, "INSERT INTO pmmd_files (entity_type,entity_id,kind,path,original_name,mime,size,amount,doc_date,uploaded_by) VALUES ('PROJECT',$pid,'INVOICE','private_storage/pmmd_tracking/chk-inv.pdf','inv.pdf','application/pdf',10,10000.00,'2026-11-15',1),('PROJECT',$pid,'BOQ','private_storage/pmmd_tracking/chk-boq.xlsx','boq.xlsx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',10,NULL,NULL,1)");
    $files = pmmd_files($conn, 'PROJECT', $pid);
    t('S2 project lists invoice + xlsx BOQ', count($files) === 2 && in_array('BOQ', array_column($files, 'kind'), true));
    $model = pmmd_report_model($conn);
    $nov = $model['periods']['monthly'][2026][10] ?? null;
    t('S2 report model Nov 2026 cost = 10000.00', $nov && $nov['key'] === '2026-11' && abs($nov['cost'] - 10000.00) < 0.005, json_encode($nov['cost'] ?? null));
    t('S2 report model Q4 2026 and year 2026 = 10000.00, Oct = 0', abs($model['periods']['quarterly'][2026][3]['cost'] - 10000) < 0.005 && abs(end($model['periods']['yearly'])['cost'] - 10000) < 0.005 && $model['periods']['monthly'][2026][9]['cost'] == 0);
    t('S2 usage for Nov 2026 = Masking tape 3', (array)$nov['usage'] === ['Masking tape' => 3], json_encode($nov['usage'] ?? null));

    foreach ([['mode=monthly periods[]=2026-11', ['mode' => 'monthly', 'periods' => ['2026-11']], true], ['periods[]=none (nothing checked = no rows)', ['periods' => ['none']], false]] as [$label, $q, $hasRow]) {
        [$out, $code] = run_page($db, $tc, 'pmmd_export.php', ['module' => 'projects'] + $q);
        $zipOk = substr($out, 0, 2) === 'PK';
        $sheet = '';
        if ($zipOk) { $tmp = tempnam(sys_get_temp_dir(), 'pmx'); file_put_contents($tmp, $out); $z = new ZipArchive(); if ($z->open($tmp) === true) { for ($i = 0; $i < $z->numFiles; $i++) $sheet .= $z->getFromIndex($i); $z->close(); } unlink($tmp); }
        t("S2 export Projects ($label): xlsx, no 400/fatal, invoice row " . ($hasRow ? 'present' : 'absent'), $code === 0 && $zipOk && stripos($out, 'Fatal error') === false && (strpos($sheet, 'Branch Renovation') !== false && strpos($sheet, '10000') !== false) === $hasRow, $zipOk ? 'zip, sheet lacks row' : substr($out, 0, 160));
    }
    [$out] = run_page($db, $tc, 'pmmd_export.php', ['module' => 'projects', 'mode' => 'monthly', 'periods' => ['2026-10']]);
    t('S2 export with a period that has no invoice still returns xlsx (empty data)', substr($out, 0, 2) === 'PK');

    $scId = pmmd_showcase_save($conn, 0, ['width_cm' => '120', 'depth_cm' => '50', 'height_cm' => '180', 'branch' => 'mm1-a', 'supplier_id' => (string)$supId, 'remarks' => '']);
    $sc = pmmd_showcase($conn, $scId);
    t('S2 first showcase code = SC-0000001', $sc['code'] === 'SC-0000001', (string)$sc['code']);
    $bad = rejected(fn() => pmmd_showcase_save($conn, 0, ['width_cm' => '1', 'depth_cm' => '1', 'height_cm' => '1', 'branch' => 'ZZ-NOPE']));
    t('S2 unknown branch rejected ("Choose a branch from the list.")', $bad === 'Choose a branch from the list.', (string)$bad);
    t('S2 rejected branch created no showcase', count(pmmd_showcases($conn)) === 1);
    pmmd_showcase_entry_add($conn, $scId, 'DEFECT', 'Cracked glass panel');

    /* ===== S3b: staff/non-TC denied, QR card read-only ===== */
    [$o1] = run_page($db, $staff, 'pmmd_file.php', ['id' => 1]);
    t('S3 staff pmmd_file.php denied (no file, 403 message)', strpos($o1, 'PMMD Team Coordinator access required') !== false && strpos($o1, 'chk-inv') === false, substr(trim($o1), 0, 120));
    [$o2] = run_page($db, $staff, 'pmmd_export.php', ['module' => 'projects']);
    t('S3 staff pmmd_export.php denied (no xlsx)', strpos($o2, 'PMMD Team Coordinator access required') !== false && substr($o2, 0, 2) !== 'PK');
    [$o3] = run_page($db, $staff, 'pmmd_tracking.php', ['tab' => 'materials']);
    t('S3 staff pmmd_tracking.php?tab=materials denied (no data)', strpos($o3, 'PMMD Team Coordinator access required') !== false && strpos($o3, 'Masking tape') === false);
    [$o4] = run_page($db, $staff, 'pmmd_tracking.php', ['tab' => 'partners', 'id' => $partnerId]);
    t('S3 staff partner detail denied, bank value not leaked', strpos($o4, 'PMMD Team Coordinator access required') !== false && strpos($o4, 'BPI-9999') === false);
    $before = (int)$mat()['current_qty'];
    [$o5] = run_page($db, $staff, 'pmmd_tracking.php', [], ['action' => 'stock_out', 'material_id' => $mid, 'qty' => '1', 'move_date' => '2026-11-07', 'location_id' => $loc, 'personnel' => '2'], 'POST');
    t('S3 staff POST stock_out denied and stock unchanged', strpos($o5, 'PMMD Team Coordinator access required') !== false && (int)$mat()['current_qty'] === $before);
    [$o6] = run_page($db, $staff, 'pmmd_tracking.php', ['tab' => 'showcases', 'id' => $scId]);
    t('S3 QR card for staff: code, branch, supplier, defect shown', strpos($o6, 'SC-0000001') !== false && strpos($o6, 'MM1-A') !== false && strpos($o6, 'Glass Supplier') !== false && strpos($o6, 'Cracked glass panel') !== false && stripos($o6, 'Fatal error') === false, substr(trim($o6), 0, 200));
    t('S3 QR card read-only: no bank, files, forms or edit actions', stripos($o6, 'bank') === false && strpos($o6, 'BDO-1234') === false && strpos($o6, 'pmmd_file.php') === false && strpos($o6, 'name="action"') === false && strpos($o6, 'showcase_entry') === false && strpos($o6, 'Add entry') === false);
    [$o7] = run_page($db, $staff, 'pmmd_tracking.php', ['tab' => 'showcases']);
    t('S3 staff showcases list (no id) still denied', strpos($o7, 'PMMD Team Coordinator access required') !== false);
    [$o8] = run_page($db, $tc, 'pmmd_tracking.php', ['tab' => 'showcases', 'id' => $scId]);
    t('S3 TC opens showcase detail (full page, QR URL)', strpos($o8, 'SC-0000001') !== false && stripos($o8, 'Fatal error') === false && strpos($o8, 'PMMD Team Coordinator access required') === false, substr(trim($o8), 0, 160));
} catch (Throwable $e) {
    t('unexpected exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    foreach ($created as $n) mysqli_query($admin, "DROP DATABASE IF EXISTS `$n`");
}
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
