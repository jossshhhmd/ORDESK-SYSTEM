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
    $dupMsg = ''; try { pmmd_partner_save($conn, 0, ['name' => '  acme builders ', 'partner_type' => 'SUPPLIER']); } catch (InvalidArgumentException $e) { $dupMsg = $e->getMessage(); }
    t('S1 duplicate partner name (case/space-insensitive) is rejected', strpos($dupMsg, 'already exists') !== false, $dupMsg);
    // V2.1040 deep test: legacy rows that already share a name (live may have them) stay editable; the rule only bites on create / real rename
    mysqli_query($conn, "INSERT INTO pmmd_partners (name, partner_type) VALUES ('Legacy Twin','SUPPLIER'),('legacy twin','SUPPLIER')");
    $twins = array_column(mysqli_fetch_all(mysqli_query($conn, "SELECT id FROM pmmd_partners WHERE LOWER(name)='legacy twin' ORDER BY id"), MYSQLI_ASSOC), 'id'); $tw = (int)$twins[0];
    $twin = ['name' => 'Legacy Twin', 'partner_type' => 'SUPPLIER'];
    t('S1b legacy duplicate: editing remarks with the same name succeeds', rejected(fn() => pmmd_partner_save($conn, $tw, ['remarks' => 'edited'] + $twin)) === null && (string)pmmd_partner($conn, $tw)['remarks'] === 'edited');
    t('S1b legacy duplicate: same name with other case / spaces counts as unchanged (succeeds)', rejected(fn() => pmmd_partner_save($conn, $tw, ['name' => '  LEGACY twin ', 'partner_type' => 'SUPPLIER'])) === null);
    t('S1b legacy duplicate: renaming to a third existing name is rejected', strpos((string)rejected(fn() => pmmd_partner_save($conn, $tw, ['name' => 'acme builders', 'partner_type' => 'SUPPLIER'])), 'already exists') !== false && pmmd_partner($conn, $tw)['name'] !== 'acme builders');
    t('S1b legacy duplicate: creating another one with that name is rejected', strpos((string)rejected(fn() => pmmd_partner_save($conn, 0, ['name' => 'LEGACY TWIN', 'partner_type' => 'SUPPLIER'])), 'already exists') !== false);
    t('S1b legacy duplicate: renaming to a free name succeeds', rejected(fn() => pmmd_partner_save($conn, $tw, ['name' => 'Legacy Twin Renamed', 'partner_type' => 'SUPPLIER'])) === null && pmmd_partner($conn, $tw)['name'] === 'Legacy Twin Renamed');
    pmmd_archive($conn, 'partner', (int)$twins[1]);
    t('S1b a name held only by an archived partner says to restore it', strpos((string)rejected(fn() => pmmd_partner_save($conn, 0, ['name' => 'Legacy Twin', 'partner_type' => 'SUPPLIER'])), 'Restore it instead') !== false);
    mysqli_query($conn, "DELETE FROM pmmd_partners WHERE id IN (" . implode(',', array_map('intval', $twins)) . ")");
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

    // Branch picker: catalog-only branches (INACTIVE retail accounts are in the Audit catalog but not in adt_branch_options) join the list, grouped.
    mysqli_query($conn, "INSERT INTO users (id,full_name,email,department,role,status,branch) VALUES (9901,'Old Ocampos','o9901@chk.test','RETAIL','RETAIL','INACTIVE','OGAL'),(9902,'Old SW','o9902@chk.test','RETAIL','RETAIL','INACTIVE','MKT2')");
    // Non-branches: H.O-only Audit entries, master-list-only typos, placeholder inventory rows; plus a real Ocampos site that exists only in the audit calendar.
    mysqli_query($conn, "CREATE TABLE audit_charge_monitoring (branch_section VARCHAR(60), business_group VARCHAR(20), area_ho VARCHAR(40))");
    mysqli_query($conn, "INSERT INTO audit_charge_monitoring VALUES ('ACCOUNTING','SW','H.O'),('SHOPIFY','SW','H.O'),('STAR','SW','H.O'),('STAR','SW','NORTH'),('CENT','SW','MM1')");
    mysqli_query($conn, "CREATE TABLE audit_charge_master_options (option_group VARCHAR(30), option_value VARCHAR(60), sort_order INT DEFAULT 0)");
    mysqli_query($conn, "INSERT INTO audit_charge_master_options (option_group, option_value) VALUES ('BRANCH_SECTION','MKRT')");
    mysqli_query($conn, "CREATE TABLE audit_cal_inventories (branch_code VARCHAR(40), area VARCHAR(40))");
    mysqli_query($conn, "INSERT INTO audit_cal_inventories VALUES ('PMMD','OTHERS'),('SM-OCAMPOS','OFJI'),('SM-OCAMPOS','OFJI')");
    $flat = pmmd_branches($conn); $grp = pmmd_branch_groups($conn);
    t('S2 non-branches are not offered (H.O-only, typo-only, placeholder rows)', !array_intersect(['ACCOUNTING', 'SHOPIFY', 'MKRT', 'PMMD'], $flat), implode(',', $flat));
    t('S2 real sites kept: STAR (H.O + NORTH), CENT, SM-OCAMPOS in Ocampos, PMBBD-WH in Other', in_array('STAR', $grp['SW'], true) && in_array('CENT', $grp['SW'], true) && in_array('SM-OCAMPOS', $grp['Ocampos'], true) && in_array('PMBBD-WH', $grp['Other'], true), json_encode($grp));
    $lg = rejected(fn() => pmmd_showcase_save($conn, 0, ['width_cm' => '1', 'depth_cm' => '1', 'height_cm' => '1', 'branch' => 'ACCOUNTING']));
    t('S2 a non-branch cannot be chosen for a new showcase', $lg === 'Choose a branch from the list.', (string)$lg);
    mysqli_query($conn, "INSERT INTO pmmd_showcases (code, width_cm, depth_cm, height_cm, branch, created_by) VALUES ('SC-9999999',1,1,1,'ACCOUNTING',1)"); $legId = (int)mysqli_insert_id($conn);
    pmmd_showcase_save($conn, $legId, ['width_cm' => '2', 'depth_cm' => '1', 'height_cm' => '1', 'branch' => 'accounting']);
    t('S2 a showcase saved earlier with a removed code can still be edited and keeps it', pmmd_showcase($conn, $legId)['branch'] === 'ACCOUNTING');
    mysqli_query($conn, "DELETE FROM pmmd_showcases WHERE id=" . $legId); mysqli_query($conn, "ALTER TABLE pmmd_showcases AUTO_INCREMENT=1");
    t('S2 branches: flat unique list incl. catalog Ocampos + SW + PMBBD-WH', array_is_list($flat) && count($flat) === count(array_unique($flat)) && in_array('OGAL', $flat, true) && in_array('MKT2', $flat, true) && in_array('PMBBD-WH', $flat, true) && in_array('MM1-A', $flat, true), implode(',', $flat));
    t('S2 branch groups: OGAL=Ocampos, MKT2=SW, PMBBD-WH=Other', in_array('OGAL', $grp['Ocampos'], true) && in_array('MKT2', $grp['SW'], true) && in_array('PMBBD-WH', $grp['Other'], true));
    $og = pmmd_showcase_save($conn, 0, ['width_cm' => '10', 'depth_cm' => '10', 'height_cm' => '10', 'branch' => 'ogal']);
    t('S2 save accepts a catalog branch that adt_branch_options lacks', pmmd_showcase($conn, $og)['branch'] === 'OGAL');
    mysqli_query($conn, "DELETE FROM pmmd_showcases WHERE id=" . (int)$og); mysqli_query($conn, "ALTER TABLE pmmd_showcases AUTO_INCREMENT=1"); // keep the SC-0000001 expectation below
    $scId = pmmd_showcase_save($conn, 0, ['width_cm' => '120', 'depth_cm' => '50', 'height_cm' => '180', 'branch' => 'mm1-a', 'supplier_id' => (string)$supId, 'remarks' => '']);
    $sc = pmmd_showcase($conn, $scId);
    t('S2 first showcase code = SC-0000001', $sc['code'] === 'SC-0000001', (string)$sc['code']);
    $bad = rejected(fn() => pmmd_showcase_save($conn, 0, ['width_cm' => '1', 'depth_cm' => '1', 'height_cm' => '1', 'branch' => 'ZZ-NOPE']));
    t('S2 unknown branch rejected ("Choose a branch from the list.")', $bad === 'Choose a branch from the list.', (string)$bad);
    t('S2 rejected branch created no showcase', count(pmmd_showcases($conn)) === 1);
    t('S2 branch filter is forgiving: partial/lowercase match, wildcard and unknown do not', count(pmmd_showcases($conn, '', false, 'MM1')) === 1 && count(pmmd_showcases($conn, '', false, 'm1-a')) === 1 && count(pmmd_showcases($conn, '', false, 'MM1-A')) === 1 && count(pmmd_showcases($conn, '', false, '%')) === 0 && count(pmmd_showcases($conn, '', false, 'ZZ')) === 0);
    pmmd_showcase_entry_add($conn, $scId, 'DEFECT', 'Cracked glass panel');

    /* ===== V2.1040 click-everything sweep ===== */
    mysqli_query($conn, "INSERT INTO pmmd_showcases (code,width_cm,depth_cm,height_cm,branch) VALUES ('SC-9000001',1,1,1,'MM1-A2')");
    t('V2.1040 sweep: branch filter MM1-A is exact (does not also list MM1-A2); partial MM1-A still matches both', count(pmmd_showcases($conn, '', false, 'MM1-A')) === 1 && count(pmmd_showcases($conn, '', false, 'MM1-A2')) === 1 && count(pmmd_showcases($conn, '', false, 'MM1-')) === 2);
    mysqli_query($conn, "DELETE FROM pmmd_showcases WHERE code='SC-9000001'");
    t('V2.1040 sweep: qty over 1,000,000 says so; negative / decimal / blank keep the whole-number message', rejected(fn() => pmmd_qty('2000000')) === 'Enter 1,000,000 or less.' && rejected(fn() => pmmd_qty('-1')) === 'Enter a whole number greater than 0.' && rejected(fn() => pmmd_qty('2.5')) === 'Enter a whole number greater than 0.' && rejected(fn() => pmmd_qty('', 0)) === 'Enter a whole number (0 or more).' && pmmd_qty('1000000') === 1000000);
    $lc = pmmd_location_save($conn, 0, 'Sweep Loc'); pmmd_archive($conn, 'location', $lc);
    t('V2.1040 sweep: adding a name that exists only as an archived location says to restore it', rejected(fn() => pmmd_location_save($conn, 0, 'sweep loc')) === 'That location already exists but is archived. Restore it instead.');
    $oneFile = ['name' => ['a.pdf', 'b.pdf'], 'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK], 'tmp_name' => ['', ''], 'size' => [1, 1]];
    t('V2.1040 sweep: two files in one INVOICE upload are refused before anything is stored (one amount per file)', rejected(fn() => pmmd_file_add($conn, 'PROJECT', $pid, 'INVOICE', ['amount' => '10', 'doc_date' => '2026-11-01'], $oneFile)) === 'Upload one invoice file at a time, each with its own amount.');

    /* ===== V2.1040 fixes (state is restored before S3b) ===== */
    // 1 archived partner already on a project / showcase survives a save; a NEW archived pick is still rejected
    pmmd_archive($conn, 'partner', $partnerId); pmmd_archive($conn, 'partner', $supId);
    $keep = ['name' => 'Branch Renovation', 'contractor_id' => $partnerId, 'supplier_ids' => [$supId]];
    pmmd_project_save($conn, $pid, $keep + ['description' => 'edited']);
    $p = pmmd_project($conn, $pid);
    t('V2.1040 #1 project save keeps archived contractor + supplier', (int)$p['contractor_id'] === $partnerId && $p['supplier_ids'] === [$supId] && $p['description'] === 'edited');
    $other = pmmd_partner_save($conn, 0, ['name' => 'Other Co', 'partner_type' => 'BOTH']);
    pmmd_archive($conn, 'partner', $other);
    t('V2.1040 #1 picking a different archived contractor is still rejected', rejected(fn() => pmmd_project_save($conn, $pid, ['contractor_id' => $other] + $keep)) === 'Choose a contractor from the directory.');
    t('V2.1040 #1 project_link contractor unchanged archived id accepted', rejected(fn() => pmmd_project_link($conn, $pid, 'contractor', $partnerId)) === null);
    pmmd_showcase_save($conn, $scId, ['width_cm' => '120', 'depth_cm' => '50', 'height_cm' => '180', 'branch' => 'mm1-a', 'supplier_id' => (string)$supId, 'remarks' => 'x']);
    t('V2.1040 #1 showcase save keeps archived supplier', (int)pmmd_showcase($conn, $scId)['supplier_id'] === $supId);
    [$ed] = run_page($db, $tc, 'pmmd_tracking.php', ['tab' => 'projects', 'id' => $pid]);
    t('V2.1040 #1 project edit form lists the archived partners (archived label)', substr_count($ed, '(archived)') >= 2 && preg_match('/<option value="' . $partnerId . '" selected>/', $ed) === 1);
    // 12 archived parents take no files / entries
    pmmd_archive($conn, 'project', $pid); pmmd_archive($conn, 'showcase', $scId);
    t('V2.1040 #12 file upload on an archived project rejected', strpos((string)rejected(fn() => pmmd_file_add($conn, 'PROJECT', $pid, 'BOQ', [], null)), 'Restore this record') === 0);
    t('V2.1040 #12 showcase entry on an archived showcase rejected', strpos((string)rejected(fn() => pmmd_showcase_entry_add($conn, $scId, 'REMARK', 'late note')), 'Restore this showcase') === 0);
    [$ap] = run_page($db, $tc, 'pmmd_tracking.php', ['tab' => 'projects', 'id' => $pid]);
    t('V2.1040 #12 archived project page shows a message instead of upload forms', strpos($ap, 'Restore this record to add files') !== false && strpos($ap, 'value="file_upload"') === false);
    foreach (['project' => $pid, 'showcase' => $scId, 'partner' => $partnerId] as $en => $rid) pmmd_archive($conn, $en, $rid, false);
    pmmd_archive($conn, 'partner', $supId, false);
    // 2 blank qty = 0 (no first stock)
    $bq = pmmd_material_save($conn, 0, ['item_name' => 'Blank qty item', 'qty' => '', 'min_qty' => '3', 'move_date' => '']);
    t('V2.1040 #2 blank Qty bought saves with 0 stock and no move', (int)pmmd_material($conn, $bq)['current_qty'] === 0 && !pmmd_moves($conn, $bq));
    // 14 LIKE wildcards are literal in all 4 searches
    t('V2.1040 #14 search "%" and "_" match nothing (materials, partners, projects, showcases)', !pmmd_materials($conn, '%') && !pmmd_materials($conn, '_') && !pmmd_partners($conn, '%') && !pmmd_projects($conn, '_') && !pmmd_showcases($conn, '%') && count(pmmd_materials($conn, 'Masking')) === 1);
    // (d) personnel picker = PMMD users (+ current user), also enforced on save
    $pu = array_map('intval', array_column(pmmd_users($conn), 'id'));
    t('V2.1040 (d) personnel picker = PMMD users only (1, 2), not MIS / RETAIL (3, 4)', $pu === [2, 1] || $pu === [1, 2], implode(',', $pu));
    t('V2.1040 (d) usage by a non-PMMD user rejected', rejected(fn() => pmmd_stock_out($conn, $mid, 1, '2026-11-06', $loc, 4, '', '')) === 'Choose valid personnel.');
    // 13 same item name twice = two chart bars, not one merged bar
    $d1 = pmmd_material_save($conn, 0, ['item_name' => 'Twin item', 'qty' => '5', 'min_qty' => '1', 'move_date' => '2026-11-02']);
    $d2 = pmmd_material_save($conn, 0, ['item_name' => 'Twin item', 'qty' => '5', 'min_qty' => '1', 'move_date' => '2026-11-02']);
    pmmd_stock_out($conn, $d1, 1, '2026-11-06', $loc, 2, '', ''); pmmd_stock_out($conn, $d2, 2, '2026-11-06', $loc, 2, '', '');
    $nv = (array)pmmd_report_model($conn)['periods']['monthly'][2026][10]['usage'];
    t('V2.1040 #13 usage grouped per item id (duplicate names get #id, plain names unchanged)', ($nv["Twin item #$d1"] ?? 0) === 1 && ($nv["Twin item #$d2"] ?? 0) === 2 && ($nv['Masking tape'] ?? 0) === 3, json_encode($nv));
    // 3 / 5 / 11 views
    [$ml] = run_page($db, $tc, 'pmmd_tracking.php', ['tab' => 'materials']);
    t('V2.1040 #5 stock bar = current vs minimum (qty 2 / min 3 = 33%, low = is-low; qty 0 = 0%)', strpos($ml, 'is-low" role="img" aria-label="2 in stock, minimum 3"><i style="width:33%"') !== false && strpos($ml, 'aria-label="0 in stock, minimum 3"><i style="width:0%"') !== false);
    t('V2.1040 #4 filter label "Used at location"', strpos($ml, 'Used at location') !== false);
    pmmd_archive($conn, 'location', $loc);
    [$nl] = run_page($db, $tc, 'pmmd_tracking.php', ['tab' => 'materials', 'id' => $mid]);
    t('V2.1040 #3 no active location: usage form replaced by message + Add location link to #pm-locs', strpos($nl, 'pmmd_tracking.php?tab=materials#pm-locs') !== false && strpos($nl, 'value="stock_out"') === false && strpos($nl, 'No location yet') !== false);
    pmmd_archive($conn, 'location', $loc, false);
    [$ll] = run_page($db, $tc, 'pmmd_tracking.php', ['tab' => 'materials', 'id' => $mid]);
    t('V2.1040 #3 with a location the usage form is back', strpos($ll, 'value="stock_out"') !== false && strpos($ll, 'No location yet') === false);
    pmmd_archive($conn, 'material', $zid);
    [$am] = run_page($db, $tc, 'pmmd_tracking.php', ['tab' => 'materials', 'id' => $zid]);
    t('V2.1040 #11 archived item: no Add stock in form', strpos($am, 'value="stock_in"') === false && strpos($am, 'Restore the item first') !== false);
    pmmd_archive($conn, 'material', $zid, false);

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
    [$o9] = run_page($db, $tc, 'pmmd_tracking.php', ['tab' => 'showcases']);
    t('S3 Add showcase uses the branch picker (radio chips + search, groups, no select)', strpos($o9, 'data-pmmd-bsearch') !== false && preg_match('/<input type="radio" name="branch" value="OGAL" required>/', $o9) && strpos($o9, 'data-pmmd-bclear') !== false && strpos($o9, '>Search branch code<') === false && strpos($o9, 'placeholder="Search branch code"') !== false && strpos($o9, 'data-pmmd-bfilter') !== false && strpos($o9, '<datalist') === false && strpos($o9, 'value="" data-pmmd-autosubmit') !== false && strpos($o9, 'value="ACCOUNTING"') === false && strpos($o9, 'value="MKT2" required') !== false && strpos($o9, '>Ocampos <b') !== false && strpos($o9, '>SW <b') !== false && strpos($o9, 'name="branch"><option') === false && strpos($o9, '<select name="branch"') === false);

    /* ===== V2.1040 zero-gap deep test ===== */
    // shared Excel writer (also used by the Adjustment helper): function body evaluated from the shipped file, output captured
    $src = file_get_contents($root . '/helpers/adjustment_report.php'); preg_match('/function arm_export_xlsx\(.*?return true;\s*\}/s', $src, $fm); eval(str_replace('function arm_export_xlsx(', 'function arm_xlsx_probe(', $fm[0]));
    $xl = function (array $rows, $sheet = null) { ob_start(); $ok = $sheet === null ? @arm_xlsx_probe('t.xlsx', ['A', 'B', 'C', 'D'], $rows) : @arm_xlsx_probe('t.xlsx', ['A', 'B', 'C', 'D'], $rows, $sheet); $b = ob_get_clean(); $tmp = tempnam(sys_get_temp_dir(), 'chk'); file_put_contents($tmp, $b); $z = new ZipArchive(); $z->open($tmp); $o = ['ok' => $ok, 'wb' => (string)$z->getFromName('xl/workbook.xml'), 'sheet' => (string)$z->getFromName('xl/worksheets/sheet1.xml')]; $z->close(); @unlink($tmp); return $o; };
    $x1 = $xl([['2026-11-01', '1250.50', "ctl\x0Bx\x01y", 12.5], ['007', '1E3', str_repeat('Ñ', 300) . ' ₱ 日本語 😀 <&>"', '1234567890123456789']]);
    t('V2.1040 xlsx writer: default sheet name stays "Adjustment Records", custom name is used when given', strpos($x1['wb'], 'name="Adjustment Records"') !== false && strpos($xl([['1', '2', '3', '4']], 'Showcase Defects')['wb'], 'name="Showcase Defects"') !== false);
    t('V2.1040 xlsx writer: control characters are removed, XML stays valid, 300-char unicode text kept', $x1['ok'] === true && @simplexml_load_string($x1['sheet']) !== false && strpos($x1['sheet'], 'ctlxy') !== false && strpos($x1['sheet'], str_repeat('Ñ', 300)) !== false && strpos($x1['sheet'], '😀') !== false);
    t('V2.1040 xlsx writer: plain numbers are numbers; 007 / 1E3 / 19-digit ids stay text (no lost zeros or precision)', preg_match('/<c r="B2"><v>1250.50<\/v>/', $x1['sheet']) === 1 && preg_match('/<c r="D2"><v>12.5<\/v>/', $x1['sheet']) === 1 && preg_match('/<c r="A3" t="inlineStr"><is><t>007</', $x1['sheet']) === 1 && preg_match('/<c r="B3" t="inlineStr"><is><t>1E3</', $x1['sheet']) === 1 && preg_match('/<c r="D3" t="inlineStr"><is><t>1234567890123456789</', $x1['sheet']) === 1);
    t('V2.1040 pmmd_mb rounds down (label never promises more than the server takes)', pmmd_mb(10 * 1048576) === '10 MB' && pmmd_mb(2031616) === '1.9 MB' && pmmd_mb(2 * 1048576) === '2 MB' && pmmd_mb(1048575) === '0.9 MB');
    [$lim1, $lim2] = pmmd_upload_limits(); t('V2.1040 upload limits: per file never above 10 MB, never above the request limit', $lim1 > 0 && $lim1 <= 10 * 1048576 && $lim1 <= $lim2);
    // every field of the add/edit forms has a real <label for> (accessible name)
    foreach ([['partners', 0], ['showcases', 0], ['projects', $pid]] as [$tb, $tid]) { [$fp] = run_page($db, $tc, 'pmmd_tracking.php', ['tab' => $tb] + ($tid ? ['id' => $tid] : [])); t("V2.1040 $tb page: no <label> without for before a field", preg_match('/<label>[^<]*<\/label><(input|select|textarea)/', $fp) === 0 && preg_match_all('/<label for="(pmf\d+)">/', $fp, $lm) >= 1 && count($lm[1]) === count(array_unique($lm[1])) && preg_match('/data-pmmd-max="\d+" data-pmmd-total="\d+"/', $fp) === ($tb === 'projects' ? 1 : 0), $tb); }
    $js = file_get_contents($root . '/assets/pmmd_tracking.js'); $css = file_get_contents($root . '/assets/pmmd_tracking.css');
    t('V2.1040 JS: pageshow unlock after Back, Esc cancels the Archive ask, group named by its question, search keeps the radio Tab stop, size limit from data-pmmd-max', strpos($js, "addEventListener('pageshow'") !== false && strpos($js, 'e.persisted') !== false && strpos($js, "e.key === 'Escape') no.click()") !== false && strpos($js, "ask.setAttribute('aria-label'") !== false && strpos($js, 'usedRadio') !== false && strpos($js, 'dataset.pmmdMax') !== false);
    t('V2.1040 JS: Back to a form clears typed values (reset + unlock) and the Tab hop runs only on the user\'s own Tab key', strpos($js, 'f.reset(); unlock(f)') !== false && strpos($js, "e.key === 'Tab' && !e.shiftKey && usedRadio") !== false && substr_count($js, "addEventListener('reset'") >= 3);
    t('V2.1040 sidebar: admin bar buttons keep the bar at 46px under ordesk-ui.css (matches the mobile header offset)', strpos(file_get_contents($root . '/sidebar.php'), 'padding:6px 9px!important;min-height:0!important') !== false && strpos(file_get_contents($root . '/sidebar.php'), '.ordesk-mobile-header{margin-top:46px}') !== false);
    t('V2.1040 CSS: the open branch filter panel is a full-width row (not squeezed by .pmmd-filters>div)', strpos($css, '.pmmd-page .pmmd-filters>.pmmd-bpanel') !== false);

    /* ===== V2.1041 System Admin permanent delete (helper level; HTTP flows in e2e.php area 10) ===== */
    require_once $root . '/helpers/ceo_approvals.php'; // ca_real_admin(), loaded by pmmd_tracking.php
    $sa = ['ordesk_admin_mode' => 'ACCESS', 'ordesk_admin_actor' => ['user_id' => 3, 'email' => $sysAdmin['email'], 'role' => 'ADMIN']];
    as_user($tc); $kid = pmmd_material_save($conn, 0, ['item_name' => 'Del check item', 'qty' => '4', 'min_qty' => '9', 'move_date' => '2026-11-02']);
    $alive = fn() => (bool)pmmd_material($conn, $kid);
    foreach (['TC direct (Laura)' => [$tc, []], 'PMMD staff' => [$staff, []], 'acting, actor not admin' => [$tc, ['ordesk_admin_mode' => 'ACCESS', 'ordesk_admin_actor' => ['user_id' => 2, 'role' => 'STAFF']]], 'acting flag without snapshot' => [$tc, ['ordesk_admin_mode' => 'ACCESS']]] as $lbl => [$u, $x]) {
        as_user($u, $x); $m = rejected(fn() => pmmd_bulk_delete($conn, 'material', [(string)$kid], 'DELETE'));
        t("V2.1041 delete denied: $lbl", $m === 'Only the System Admin can delete records permanently.' && $alive(), (string)$m);
    }
    as_user($sysAdmin); t('V2.1041 helper allows System Admin direct too (same as LGT); the page itself returns 403 for them (e2e area 10)', rejected(fn() => pmmd_bulk_delete($conn, 'material', [(string)$kid], 'delete')) === 'Type DELETE to confirm.');
    as_user($tc, $sa);
    t('V2.1041 wrong confirm text denied', rejected(fn() => pmmd_bulk_delete($conn, 'material', [(string)$kid], 'delete')) === 'Type DELETE to confirm.' && $alive());
    t('V2.1041 nested array / non-digit / zero ids are dropped (intval([..]) would be 1)', rejected(fn() => pmmd_bulk_delete($conn, 'material', [[(string)$kid], '1e1', '0', '', null, true, 1.5], 'DELETE')) === 'Select at least one record.' && $alive());
    t('V2.1041 unknown type + over 200 rejected', rejected(fn() => pmmd_bulk_delete($conn, 'pmmd_materials', [(string)$kid], 'DELETE')) === 'Unknown record type.' && rejected(fn() => pmmd_bulk_delete($conn, 'material', array_map('strval', range(1, 201)), 'DELETE')) === 'Select at most 200 records at a time.');
    $res = pmmd_bulk_delete($conn, 'material', [(string)$kid, (string)$kid, $kid], 'DELETE');
    t('V2.1041 System Admin acting as TC deletes; duplicate ids count once; moves gone', $res === ['count' => 1, 'skipped' => []] && !$alive() && !pmmd_moves($conn, $kid));
    // dashboard counters: Project Cost (INVOICE amounts) and Showcase Defects drop when the project / showcase is deleted
    $yr = function () use ($conn) { foreach (pmmd_report_model($conn)['periods']['yearly'] as $p) if ($p['key'] === '2026') return [(float)$p['cost'], array_sum((array)$p['defects'])]; return [null, null]; };
    as_user($tc); $cp = pmmd_project_save($conn, 0, ['name' => 'Del cost project']); $cs = pmmd_showcase_save($conn, 0, ['width_cm' => '1', 'depth_cm' => '1', 'height_cm' => '1', 'branch' => 'MM1-A', 'supplier_id' => '0']);
    ap_exec($conn, "INSERT INTO pmmd_files (entity_type, entity_id, kind, path, original_name, amount, doc_date) VALUES ('PROJECT', ?, 'INVOICE', 'private_storage/pmmd_tracking/none.pdf', 'inv.pdf', 777.25, '2026-11-15')", 'i', $cp);
    pmmd_showcase_entry_add($conn, $cs, 'DEFECT', 'del check defect');
    [$c0, $d0] = $yr(); as_user($tc, $sa); pmmd_bulk_delete($conn, 'project', [(string)$cp], 'DELETE'); pmmd_bulk_delete($conn, 'showcase', [(string)$cs], 'DELETE'); [$c1, $d1] = $yr();
    t('V2.1041 dashboard Project Cost 2026 drops by the deleted invoice; Showcase Defects drops by 1', abs($c0 - $c1 - 777.25) < 0.001 && $d0 - $d1 === 1, "$c0->$c1 / $d0->$d1");
    t('V2.1041 second identical call deletes nothing', rejected(fn() => pmmd_bulk_delete($conn, 'material', [(string)$kid], 'DELETE')) === 'Those records no longer exist.');
    t('V2.1041 LGT bulk delete still uses the same ca_real_admin check (unchanged)', strpos(file_get_contents($root . '/helpers/ceo_approvals.php'), "if (!ca_real_admin()) throw new InvalidArgumentException('Only the System Admin can delete requests.');") !== false);
    $vw = file_get_contents($root . '/pmmd_tracking_view.php');
    t('V2.1041 view: delete UI only when ca_real_admin, no native confirm/overlay, version bumped', strpos($vw, '$canDel_ = empty($readOnlyCard) && ca_real_admin();') !== false && strpos($vw, "\$ver_ = '2.1041';") !== false && strpos($js, 'confirm(') === false);
    t('V2.1041 JS: Delete stays off until DELETE typed, Esc closes, unlock re-checks the text', strpos($js, "go.disabled = conf.value !== 'DELETE'") !== false && strpos($js, "if (e.key === 'Escape') close()") !== false && strpos($js, "querySelector('[name=\"confirm_text\"]')?.dispatchEvent") !== false);
} catch (Throwable $e) {
    t('unexpected exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    foreach ($created as $n) mysqli_query($admin, "DROP DATABASE IF EXISTS `$n`");
}
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
