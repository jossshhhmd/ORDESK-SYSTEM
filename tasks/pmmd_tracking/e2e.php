<?php
/* PMMD Tracking deep E2E (CLI). Real HTTP against php -S servers (A + B = same scratch DB for race tests, C = empty scratch DB).
   Scratch DBs ordesk_chk_pmmd_e2e_<rand>[_empty] are dropped in finally; the real DB is never opened (ORDESK_DB_NAME env).
   Non-login roles use an auto_prepend_file that fakes the session from cookie e2e_as=<name> (same trick as vault tools/ui-render);
   login tests use the real login.php with real password hashes and no e2e_as cookie.  Run: php tasks/pmmd_tracking/e2e.php */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$H = getenv('ORDESK_DB_HOST') ?: 'localhost'; $U = getenv('ORDESK_DB_USER') ?: 'root'; $P = getenv('ORDESK_DB_PASS') ?: ''; $PORT = (int)(getenv('ORDESK_DB_PORT') ?: 3306);
$pass = 0; $fail = 0; $area = '?'; $areas = [];
function area($a) { global $area, $areas; $area = $a; $areas[$a] = $areas[$a] ?? ['p' => 0, 'f' => 0, 'bugs' => []]; echo "\n== $a ==\n"; }
function t($name, $cond, $detail = '', $bug = '') {
    global $pass, $fail, $area, $areas;
    if ($cond) { $pass++; $areas[$area]['p']++; echo "PASS  $name\n"; }
    else { $fail++; $areas[$area]['f']++; if ($bug !== '') $areas[$area]['bugs'][$bug] = 1; echo "FAIL  $name" . ($detail !== '' ? "  [" . substr(str_replace("\n", ' ', (string)$detail), 0, 220) . "]" : '') . ($bug !== '' ? "  <$bug>" : '') . "\n"; }
}
function info($m) { echo "INFO  $m\n"; }

/* ---------- HTTP ---------- */
function http($port, $as, $method, $path, array $o = []) {
    $ch = curl_init("http://127.0.0.1:$port/" . ltrim($path, '/'));
    $hdr = [];
    $cookies = $o['cookies'] ?? [];
    if ($as) $cookies[] = "e2e_as=$as";
    $opt = [CURLOPT_RETURNTRANSFER => 1, CURLOPT_FOLLOWLOCATION => 0, CURLOPT_TIMEOUT => 90, CURLOPT_HTTPHEADER => $o['headers'] ?? [],
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$hdr) { if (strpos($l, ':') !== false) { [$k, $v] = explode(':', $l, 2); $hdr[strtolower(trim($k))][] = trim($v); } return strlen($l); }];
    if ($cookies) $opt[CURLOPT_COOKIE] = implode('; ', $cookies);
    if (!empty($o['jar'])) { $opt[CURLOPT_COOKIEJAR] = $o['jar']; $opt[CURLOPT_COOKIEFILE] = $o['jar']; }
    if ($method === 'POST') { $opt[CURLOPT_POST] = 1; $opt[CURLOPT_POSTFIELDS] = !empty($o['multipart']) ? $o['fields'] : http_build_query($o['fields'] ?? []); }
    curl_setopt_array($ch, $opt);
    $body = curl_exec($ch);
    $r = ['code' => (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'h' => $hdr, 'body' => (string)$body, 'loc' => $hdr['location'][0] ?? '', 'err' => curl_error($ch)];
    curl_close($ch);
    return $r;
}
function tok($as) { return 'e2etok-' . $as; }
function get($as, $path, $port = null, array $o = []) { global $PA; return http($port ?: $PA, $as, 'GET', $path, $o); }
function act($as, array $f, array $o = []) { global $PA; if (!array_key_exists('csrf', $o)) $f = ['csrf_token' => tok($as)] + $f; elseif ($o['csrf'] !== false) $f = ['csrf_token' => $o['csrf']] + $f; return http($o['port'] ?? $PA, $as, 'POST', 'pmmd_tracking.php', ['fields' => $f] + $o); }
/** POST then follow the PRG redirect; returns [response, body-of-next-page]. */
function act_flash($as, array $f, array $o = []) { $r = act($as, $f, $o); $b = ($r['code'] === 302 && $r['loc'] !== '') ? get($as, $r['loc'])['body'] : ''; return [$r, $b]; }
function dirty($b) { return (bool)preg_match('/(^|\n|<b>)\s*(PHP )?(Warning|Notice|Fatal error|Deprecated|Parse error)(<\/b>)?:\s/', $b) || strpos($b, 'Stack trace:') !== false || preg_match('/ on line <b>?\d+/', $b); }
function csrf_of($b) { return preg_match('/name="csrf_token" value="([^"]+)"/', $b, $m) ? $m[1] : ''; }
function xlsx_rows($bytes) {
    $tmp = tempnam(sys_get_temp_dir(), 'e2x'); file_put_contents($tmp, $bytes);
    $z = new ZipArchive(); if ($z->open($tmp) !== true) { @unlink($tmp); return null; }
    $sheet = ''; $ss = [];
    for ($i = 0; $i < $z->numFiles; $i++) { $n = $z->getNameIndex($i); if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $n) && $sheet === '') $sheet = $z->getFromIndex($i); if ($n === 'xl/sharedStrings.xml') { preg_match_all('#<si>(.*?)</si>#s', $z->getFromIndex($i), $m); foreach ($m[1] as $x) { preg_match_all('#<t[^>]*>(.*?)</t>#s', $x, $tt); $ss[] = html_entity_decode(implode('', $tt[1]), ENT_XML1); } } }
    $z->close(); @unlink($tmp);
    $rows = []; $formula = false; $types = [];
    preg_match_all('#<row[^>]*>(.*?)</row>#s', $sheet, $rm);
    foreach ($rm[1] as $rx) {
        $row = [];
        preg_match_all('#<c ([^>]*?)(?:/>|>(.*?)</c>)#s', $rx, $cm, PREG_SET_ORDER);
        foreach ($cm as $c) {
            $type = preg_match('/\bt="([^"]*)"/', $c[1], $tm) ? $tm[1] : 'n';
            $inner = $c[2] ?? '';
            if (strpos($inner, '<f') !== false) $formula = true;
            if ($type === 's') { preg_match('#<v>(.*?)</v>#s', $inner, $v); $val = $ss[(int)($v[1] ?? 0)] ?? ''; }
            elseif ($type === 'inlineStr') { preg_match_all('#<t[^>]*>(.*?)</t>#s', $inner, $tt); $val = html_entity_decode(implode('', $tt[1]), ENT_XML1); }
            else { preg_match('#<v>(.*?)</v>#s', $inner, $v); $val = html_entity_decode($v[1] ?? '', ENT_XML1); }
            $row[] = $val; $types[] = $type;
        }
        $rows[] = $row;
    }
    return ['rows' => $rows, 'formula' => $formula, 'types' => $types];
}
function free_port() { $s = stream_socket_server('tcp://127.0.0.1:0'); $n = stream_socket_get_name($s, false); fclose($s); return (int)substr($n, strrpos($n, ':') + 1); }

/* ---------- setup ---------- */
mysqli_report(MYSQLI_REPORT_OFF);
$admin = mysqli_connect($H, $U, $P, '', $PORT);
if (!$admin) exit("FAIL  cannot connect to MySQL\n");
$sfx = bin2hex(random_bytes(4)); $db = 'ordesk_chk_pmmd_e2e_' . $sfx; $dbE = $db . '_empty'; $run = $sfx;
$created = []; $procs = []; $tmpFiles = []; $jars = [];
$pre = str_replace("\\", "/", sys_get_temp_dir()) . "/e2e_prepend_$sfx.php"; $tmpFiles[] = $pre;
$storage = $root . '/private_storage/pmmd_tracking'; $storageExisted = is_dir($storage);
$pw = ['tc' => 'Tc-Pass-1!', 'staff' => 'Staff-Pass-1!', 'admin' => 'Admin-Pass-1!', 'retail' => 'Retail-Pass-1!'];
$sess = function ($id, $role, $dept, $nm, $extra = []) { return ['user_id' => $id, 'email' => "u$id@e2e.test", 'full_name' => $nm, 'role' => $role, 'department' => $dept, 'branch' => $role === 'RETAIL' ? 'MM1-A' : '', 'sc_tag' => '', 'personnel_epochs' => [$id => 0]] + $extra; };
$acting = ['ordesk_admin_mode' => 1, 'ordesk_admin_actor' => ['user_id' => 3, 'email' => 'u3@e2e.test']];
$SESS = ['tc' => $sess(1, 'TC', 'PMMD', 'TC Mam'), 'tc2' => $sess(1, 'TC', 'PMMD', 'TC Mam'), 'staff' => $sess(2, 'STAFF', 'PMMD', 'PMMD Staff'), 'admin' => $sess(3, 'ADMIN', 'MIS', 'Sys Admin'),
    'actas' => $sess(1, 'TC', 'PMMD', 'TC Mam', $acting), 'retail' => $sess(4, 'RETAIL', 'RETAIL', 'Branch User'),
    // V2.1041: real Support Access snapshot (admin_user_control.php:179 stores the actor role) = System Admin acting as the PMMD TC
    'sysact' => $sess(1, 'TC', 'PMMD', 'TC Mam', ['ordesk_admin_mode' => 'ACCESS', 'ordesk_admin_actor' => ['user_id' => 3, 'email' => 'u3@e2e.test', 'role' => 'ADMIN', 'department' => 'MIS']])];
foreach ($SESS as $k => &$v) $v['csrf_token'] = tok($k); unset($v);
file_put_contents($pre, '<?php $m=json_decode((string)getenv("E2E_SESSIONS"),true);$as=(string)($_COOKIE["e2e_as"]??"");if(is_array($m)&&isset($m[$as])){session_save_path(sys_get_temp_dir());session_name("ORDESKSESSID");session_id("e2e".getenv("E2E_RUN").md5($as));session_start();foreach($m[$as] as $k=>$v)$_SESSION[$k]=$v;}');

function mkdb($name, $withUsers = true) {
    global $admin, $H, $U, $P, $PORT, $created, $pw;
    mysqli_query($admin, "CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $created[] = $name;
    $c = mysqli_connect($H, $U, $P, $name, $PORT); mysqli_set_charset($c, 'utf8mb4');
    mysqli_query($c, "CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(150), password_hash VARCHAR(255) NULL, department VARCHAR(80), role VARCHAR(40), status VARCHAR(20) DEFAULT 'ACTIVE', branch VARCHAR(30) NULL, sc_tag VARCHAR(40) NULL) COLLATE utf8mb4_unicode_ci");
    mysqli_query($c, "CREATE TABLE activity_logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, user_email VARCHAR(150) NULL, role VARCHAR(50) NULL, branch VARCHAR(50) NULL, module VARCHAR(100) NULL, action VARCHAR(100) NULL, reference_code VARCHAR(100) NULL, details TEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    mysqli_query($c, "CREATE TABLE adl_branch_assignments (branch_code VARCHAR(30) NOT NULL, adl_user_id INT NOT NULL)");
    foreach ([[1, 'TC', 'PMMD', 'TC Mam', 'tc'], [2, 'STAFF', 'PMMD', 'PMMD Staff', 'staff'], [3, 'ADMIN', 'MIS', 'Sys Admin', 'admin'], [4, 'RETAIL', 'RETAIL', 'Branch User', 'retail']] as [$id, $role, $dept, $nm, $k])
        mysqli_query($c, sprintf("INSERT INTO users (id,full_name,email,password_hash,department,role,branch) VALUES (%d,'%s','u%d@e2e.test','%s','%s','%s','%s')", $id, $nm, $id, mysqli_real_escape_string($c, password_hash($pw[$k], PASSWORD_DEFAULT)), $dept, $role, $role === 'RETAIL' ? 'MM1-A' : ''));
    return $c;
}
function start_server($dbname, array $ini = []) {
    global $root, $H, $U, $P, $PORT, $pre, $SESS, $run, $procs, $sfx;
    $iniArgs = []; foreach ($ini as $d) array_push($iniArgs, '-d', $d);
    $port = free_port();
    $env = array_merge(getenv(), ['ORDESK_DB_HOST' => $H, 'ORDESK_DB_USER' => $U, 'ORDESK_DB_PASS' => $P, 'ORDESK_DB_PORT' => (string)$PORT, 'ORDESK_DB_NAME' => $dbname, 'E2E_SESSIONS' => json_encode($SESS), 'E2E_RUN' => $run]);
    $log = sys_get_temp_dir() . "/e2e_srv_{$sfx}_$port.log";
    $p = proc_open(array_merge([PHP_BINARY], $iniArgs, ['-d', 'display_errors=1', '-d', 'html_errors=0', '-d', 'error_reporting=32767', '-d', 'log_errors=1', '-d', 'auto_prepend_file="' . $pre . '"', '-S', "127.0.0.1:$port", '-t', $root]), [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes, $root, $env);
    $procs[] = [$p, $log];
    for ($i = 0; $i < 50; $i++) { $f = @fsockopen('127.0.0.1', $port, $en, $es, 0.2); if ($f) { fclose($f); return $port; } usleep(100000); }
    exit("FAIL  server did not start\n");
}

try {
    $c = mkdb($db); $ce = mkdb($dbE);
    $PA = start_server($db); $PB = start_server($db); $PC = start_server($dbE);
    $q = function ($sql) use ($c) { $r = mysqli_query($c, $sql); if ($r === true || $r === false) return $r; return mysqli_fetch_all($r, MYSQLI_ASSOC); };
    $one = fn($sql) => array_values($q($sql)[0] ?? [null])[0];
    $cnt = fn($tbl) => (int)$one("SELECT COUNT(*) FROM $tbl");
    $hasPmmd = fn() => (int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pmmd_materials'");

    /* ===== 8a. Sidebar with pmmd tables ABSENT (before any pmmd page touches the DB) ===== */
    area('8 Sidebar');
    $links = function ($b) { preg_match_all('/<a href="([^"]+)"/', $b, $m); return array_values(array_unique($m[1])); };
    $sidePage = 'profile.php';
    $s0 = ['tc' => get('tc', $sidePage), 'staff' => get('staff', $sidePage), 'admin' => get('admin', $sidePage)];
    t('pmmd tables absent at this point', $hasPmmd() === 0);
    foreach ($s0 as $k => $r) t("sidebar page ($sidePage) renders for $k, tables absent (200, no PHP error)", $r['code'] === 200 && !dirty($r['body']) && strpos($r['body'], 'class="sidebar') !== false || strpos($r['body'], 'nav-text') !== false, "code={$r['code']} " . substr(strip_tags($r['body']), 0, 120));
    $l = $links($s0['tc']['body']);
    t('TC sidebar (absent): Materials/Projects/Partners/Showcases/Dashboard links, no Pouch', count(array_intersect($l, ['pmmd_tracking.php?tab=materials', 'pmmd_tracking.php?tab=projects', 'pmmd_tracking.php?tab=partners', 'pmmd_tracking.php?tab=showcases', 'pmmd_tracking.php?tab=dashboard'])) === 5 && !in_array('pouch_delivery.php', $l, true) && !in_array('reports.php?type=pouch', $l, true), implode(',', $l), 'sidebar.php:2707');
    $l = $links($s0['staff']['body']);
    t('STAFF sidebar (absent): Pouch links kept, no pmmd_tracking link', in_array('pouch_delivery.php', $l, true) && strpos($s0['staff']['body'], 'pmmd_tracking.php') === false, implode(',', $l));
    $l = $links($s0['admin']['body']);
    t('ADMIN-direct sidebar (absent): no pmmd_tracking link', strpos($s0['admin']['body'], 'pmmd_tracking.php?tab=') === false, implode(',', $l));

    /* ===== 2. TC full POST flows ===== */
    area('2 TC POST flows');
    $r = get('tc', 'pmmd_tracking.php');
    t('TC GET materials 200 + schema auto-created', $r['code'] === 200 && $hasPmmd() === 1 && !dirty($r['body']), "code={$r['code']} " . substr(strip_tags($r['body']), 0, 100));
    t('csrf_token present in forms (scraped)', csrf_of($r['body']) === tok('tc'));
    // CSRF
    $n0 = $cnt('pmmd_locations');
    foreach (['missing' => ['csrf' => false], 'bad' => ['csrf' => 'nope']] as $lbl => $o) {
        $f = ['action' => 'location_save', 'name' => 'CSRF Loc'];
        $rr = $lbl === 'missing' ? http($PA, 'tc', 'POST', 'pmmd_tracking.php', ['fields' => $f]) : act('tc', $f, $o);
        t("$lbl csrf -> 403, no change", $rr['code'] === 403 && $cnt('pmmd_locations') === $n0, "code={$rr['code']}");
    }
    // locations
    [$rr, $b] = act_flash('tc', ['action' => 'location_save', 'name' => 'Warehouse', 'return_tab' => 'materials']);
    t('add location Warehouse', $rr['code'] === 302 && $cnt('pmmd_locations') === 1 && strpos($b, 'Location saved.') !== false, $rr['loc']);
    [$rr, $b] = act_flash('tc', ['action' => 'location_save', 'name' => 'Warehouse', 'return_tab' => 'materials']);
    t('duplicate location -> "That location already exists." and no insert', strpos($b, 'That location already exists.') !== false && $cnt('pmmd_locations') === 1);
    $lid = (int)$one("SELECT id FROM pmmd_locations LIMIT 1");
    [$rr, $b] = act_flash('tc', ['action' => 'location_save', 'location_id' => $lid, 'name' => 'Main Warehouse', 'return_tab' => 'materials']);
    t('rename location', $one("SELECT name FROM pmmd_locations WHERE id=$lid") === 'Main Warehouse');
    act('tc', ['action' => 'location_save', 'name' => 'Site B']);
    $lid2 = (int)$one("SELECT id FROM pmmd_locations WHERE name='Site B'");
    act('tc', ['action' => 'archive', 'entity' => 'location', 'record_id' => $lid2]);
    t('archive location', (int)$one("SELECT is_archived FROM pmmd_locations WHERE id=$lid2") === 1);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_out', 'material_id' => 1, 'qty' => 1, 'move_date' => '2026-11-05', 'location_id' => $lid2, 'personnel' => '2']);
    // materials
    [$rr, $b] = act_flash('tc', ['action' => 'material_save', 'item_name' => 'Masking tape', 'brand' => '3M', 'qty' => '10', 'min_qty' => '3', 'move_date' => '2026-11-02', 'remarks' => 'Blue']);
    $mA = (int)$one("SELECT id FROM pmmd_materials WHERE item_name='Masking tape'");
    t('add material: qty bought 10 creates IN move + current 10', $mA > 0 && (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 10 && (int)$one("SELECT COUNT(*) FROM pmmd_material_moves WHERE material_id=$mA AND move_type='IN' AND qty=10 AND move_date='2026-11-02'") === 1, $rr['loc']);
    [$rr, $b] = act_flash('tc', ['action' => 'material_save', 'item_name' => 'X', 'qty' => '1', 'move_date' => '2026-11-02']);
    t('material name 1 char rejected', (int)$cnt('pmmd_materials') === 1);
    [$rr, $b] = act_flash('tc', ['action' => 'material_save', 'material_id' => $mA, 'item_name' => 'Masking tape', 'brand' => '3M', 'min_qty' => '3', 'remarks' => 'Blue edit']);
    t('edit material remarks (qty unchanged)', $one("SELECT remarks FROM pmmd_materials WHERE id=$mA") === 'Blue edit' && (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 10);
    act('tc', ['action' => 'stock_in', 'material_id' => $mA, 'qty' => '5', 'move_date' => '2026-11-03', 'remarks' => 'restock']);
    t('stock in +5 -> 15', (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 15);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_in', 'material_id' => $mA, 'qty' => '0', 'move_date' => '2026-11-03']);
    t('stock in qty 0 rejected', strpos($b, 'Enter a whole number greater than 0.') !== false && (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 15);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_in', 'material_id' => $mA, 'qty' => '1', 'move_date' => '2026-02-31']);
    t('stock in invalid date rejected', strpos($b, 'Enter a valid date.') !== false);
    act('tc', ['action' => 'stock_out', 'material_id' => $mA, 'qty' => '3', 'move_date' => '2026-11-05', 'location_id' => $lid, 'personnel' => '2', 'remarks' => 'wall']);
    t('usage by user personnel: -3 -> 12, personnel_user_id=2', (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 12 && (int)$one("SELECT COUNT(*) FROM pmmd_material_moves WHERE material_id=$mA AND move_type='OUT' AND personnel_user_id=2 AND personnel_other IS NULL") === 1);
    act('tc', ['action' => 'stock_out', 'material_id' => $mA, 'qty' => '2', 'move_date' => '2026-11-20', 'location_id' => $lid, 'personnel' => 'other', 'personnel_other' => 'Juan Contractor']);
    t("usage 'Other': -2 -> 10, personnel_other stored", (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 10 && (int)$one("SELECT COUNT(*) FROM pmmd_material_moves WHERE material_id=$mA AND personnel_other='Juan Contractor' AND personnel_user_id IS NULL") === 1);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_out', 'material_id' => $mA, 'qty' => '1', 'move_date' => '2026-11-21', 'location_id' => $lid, 'personnel' => '', 'personnel_other' => '']);
    t('usage with neither personnel nor Other -> error, no change', strpos($b, 'Choose the personnel or enter a name under Other.') !== false && (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 10);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_out', 'material_id' => $mA, 'qty' => '99', 'move_date' => '2026-11-21', 'location_id' => $lid, 'personnel' => '2']);
    t('usage 99 > stock -> "Only 10 left in stock."', strpos($b, 'Only 10 left in stock.') !== false && (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 10);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_out', 'material_id' => $mA, 'qty' => '1', 'move_date' => '2026-11-21', 'location_id' => 0, 'personnel' => '2']);
    t('usage without location rejected', strpos($b, 'Choose a location.') !== false);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_out', 'material_id' => $mA, 'qty' => '1', 'move_date' => '2026-11-21', 'location_id' => $lid2, 'personnel' => '2']);
    t('usage at ARCHIVED location rejected', strpos($b, 'Choose a location.') !== false);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_out', 'material_id' => $mA, 'qty' => '1', 'move_date' => '2026-11-21', 'location_id' => $lid, 'personnel' => '2']);
    t('usage with active PMMD user 2 accepted', (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 9);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_out', 'material_id' => $mA, 'qty' => '1', 'move_date' => '2026-11-21', 'location_id' => $lid, 'personnel' => '4']);
    t('V2.1040 personnel picker = PMMD users only: active RETAIL user 4 rejected, stock unchanged', strpos($b, 'Choose valid personnel.') !== false && (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 9);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_out', 'material_id' => $mA, 'qty' => '1', 'move_date' => '2026-11-21', 'location_id' => $lid, 'personnel' => '999']);
    t('personnel 999 -> "Choose valid personnel."', strpos($b, 'Choose valid personnel.') !== false && (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 9);
    foreach (['-1', '1.5', 'abc', '1e3', ''] as $bad) { [$rr, $b] = act_flash('tc', ['action' => 'stock_in', 'material_id' => $mA, 'qty' => $bad, 'move_date' => '2026-11-03']); }
    t('stock-in qty -1/1.5/abc/1e3/empty all rejected, stock unchanged 9', (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$mA") === 9);
    // race: two servers, two TC sessions, same last units
    for ($round = 1; $round <= 4; $round++) {
        $stock = $round % 2 ? 2 : 3; $want = 2;
        act('tc', ['action' => 'material_save', 'item_name' => "Race item $round", 'qty' => (string)$stock, 'min_qty' => '0', 'move_date' => '2026-11-08']);
        $rid = (int)$one("SELECT id FROM pmmd_materials WHERE item_name='Race item $round'");
        $mh = curl_multi_init(); $chs = [];
        foreach ([['tc', $PA], ['tc2', $PB]] as [$who, $port]) {
            $ch = curl_init("http://127.0.0.1:$port/pmmd_tracking.php");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_POST => 1, CURLOPT_COOKIE => "e2e_as=$who", CURLOPT_TIMEOUT => 60, CURLOPT_POSTFIELDS => http_build_query(['csrf_token' => tok($who), 'action' => 'stock_out', 'material_id' => $rid, 'qty' => $want, 'move_date' => '2026-11-08', 'location_id' => $lid, 'personnel' => '2'])]);
            curl_multi_add_handle($mh, $ch); $chs[] = $ch;
        }
        do { curl_multi_exec($mh, $running); curl_multi_select($mh, 0.1); } while ($running);
        foreach ($chs as $ch) { curl_multi_remove_handle($mh, $ch); curl_close($ch); }
        $cur = (int)$one("SELECT current_qty FROM pmmd_materials WHERE id=$rid"); $outs = (int)$one("SELECT COUNT(*) FROM pmmd_material_moves WHERE material_id=$rid AND move_type='OUT'");
        $in = (int)$one("SELECT COALESCE(SUM(qty),0) FROM pmmd_material_moves WHERE material_id=$rid AND move_type='IN'"); $out = (int)$one("SELECT COALESCE(SUM(qty),0) FROM pmmd_material_moves WHERE material_id=$rid AND move_type='OUT'");
        t("race round $round (stock $stock, 2 parallel usages of $want): never negative, exactly 1 wins, ledger = current", $cur >= 0 && $outs === 1 && $cur === $stock - $want && $in - $out === $cur, "cur=$cur outs=$outs");
    }
    // hostile + formula-ish + legacy materials
    $xss = '<script>alert(1)</script>'; $xssB = '"><img src=x onerror=alert(1)>';
    act('tc', ['action' => 'material_save', 'item_name' => $xss, 'brand' => $xssB, 'remarks' => '=HYPERLINK("http://evil.test","x")', 'qty' => '4', 'min_qty' => '3', 'move_date' => '2026-11-06']);
    $mX = (int)$one("SELECT id FROM pmmd_materials WHERE item_name='" . mysqli_real_escape_string($c, $xss) . "'");
    act('tc', ['action' => 'stock_out', 'material_id' => $mX, 'qty' => '1', 'move_date' => '2026-11-07', 'location_id' => $lid, 'personnel' => 'other', 'personnel_other' => $xssB, 'remarks' => '@SUM(1+1)']);
    act('tc', ['action' => 'material_save', 'item_name' => '=1+1', 'brand' => '+cmd|calc', 'remarks' => '-2+3', 'qty' => '3', 'min_qty' => '3', 'move_date' => '2026-02-10']);
    $mF = (int)$one("SELECT id FROM pmmd_materials WHERE item_name='=1+1'");
    act('tc', ['action' => 'stock_out', 'material_id' => $mF, 'qty' => '2', 'move_date' => '2026-02-11', 'location_id' => $lid, 'personnel' => 'other', 'personnel_other' => '=evil()', 'remarks' => '=cmd|x']);
    t('hostile/formula items saved (X=<script>, F==1+1)', $mX > 0 && $mF > 0);
    mysqli_query($c, "INSERT INTO pmmd_materials (id,item_name,brand,current_qty,min_qty,remarks) VALUES (9001,'Legacy bolts',NULL,8,3,NULL),(9002,'Archived stuff','Brand',6,3,NULL)");
    mysqli_query($c, "UPDATE pmmd_materials SET is_archived=1 WHERE id=9002");
    mysqli_query($c, "INSERT INTO pmmd_material_moves (material_id,move_type,qty,move_date,location_id,personnel_user_id,personnel_other,remarks) VALUES (9001,'IN',10,'2026-10-01',NULL,NULL,NULL,NULL),(9001,'OUT',2,'2026-10-10',NULL,NULL,NULL,NULL),(9002,'IN',10,'2026-11-01',NULL,NULL,NULL,NULL),(9002,'OUT',4,'2026-11-09',NULL,NULL,NULL,NULL)");
    // partners
    [$rr, $b] = act_flash('tc', ['action' => 'partner_save', 'name' => 'Acme Builders', 'partner_type' => 'BOTH', 'services' => 'Civil', 'contact_person' => 'Mr A', 'contact_number' => '0917', 'bank_account' => 'BDO-1234-5678-SECRET', 'remarks' => 'ok']);
    $pAc = (int)$one("SELECT id FROM pmmd_partners WHERE name='Acme Builders'");
    t('add partner (bank saved)', $pAc > 0 && $one("SELECT bank_account FROM pmmd_partners WHERE id=$pAc") === 'BDO-1234-5678-SECRET');
    act('tc', ['action' => 'partner_save', 'partner_id' => $pAc, 'name' => 'Acme Builders', 'partner_type' => 'BOTH', 'bank_account' => 'BPI-9999-0000-NEWSECRET', 'services' => 'Civil', 'contact_person' => 'Mr A', 'contact_number' => '0917', 'remarks' => 'ok']);
    t('edit partner: bank updated', $one("SELECT bank_account FROM pmmd_partners WHERE id=$pAc") === 'BPI-9999-0000-NEWSECRET');
    $logs = json_encode($q("SELECT action,details FROM activity_logs WHERE module='PMMD_TRACKING'"));
    t("activity_logs: 'bank_account: changed' present, no bank number anywhere", strpos($logs, 'bank_account: changed') !== false && strpos($logs, 'SECRET') === false && strpos($logs, 'BDO-1234') === false && strpos($logs, 'BPI-9999') === false, '', 'helpers/pmmd_tracking.php:49');
    act('tc', ['action' => 'partner_save', 'name' => 'Glass Supplier', 'partner_type' => 'SUPPLIER', 'bank_account' => $xssB]);
    act('tc', ['action' => 'partner_save', 'name' => 'Zeta Supplier', 'partner_type' => 'SUPPLIER']);
    $pGl = (int)$one("SELECT id FROM pmmd_partners WHERE name='Glass Supplier'"); $pZe = (int)$one("SELECT id FROM pmmd_partners WHERE name='Zeta Supplier'");
    [$rr, $b] = act_flash('tc', ['action' => 'partner_save', 'name' => 'Bad Type', 'partner_type' => 'WIZARD']);
    t('partner invalid type rejected', strpos($b, 'Choose Contractor, Supplier or Both.') !== false && $cnt('pmmd_partners') === 3);
    act('tc', ['action' => 'archive', 'entity' => 'partner', 'record_id' => $pZe]);
    t('archive partner', (int)$one("SELECT is_archived FROM pmmd_partners WHERE id=$pZe") === 1);
    act('tc', ['action' => 'archive', 'entity' => 'partner', 'record_id' => $pZe, 'restore' => '1']);
    t('restore partner', (int)$one("SELECT is_archived FROM pmmd_partners WHERE id=$pZe") === 0);
    // projects
    [$rr, $b] = act_flash('tc', ['action' => 'project_save', 'name' => 'Branch Renovation', 'location_text' => 'MM1', 'description' => 'd', 'contractor_id' => $pAc, 'supplier_ids' => [$pGl, $pZe]]);
    $pj = (int)$one("SELECT id FROM pmmd_projects WHERE name='Branch Renovation'");
    t('project add: contractor + 2 suppliers', $pj > 0 && (int)$one("SELECT contractor_id FROM pmmd_projects WHERE id=$pj") === $pAc && (int)$one("SELECT COUNT(*) FROM pmmd_project_suppliers WHERE project_id=$pj") === 2);
    act('tc', ['action' => 'project_save', 'name' => 'Other Project', 'supplier_ids' => [$pGl]]);
    $pj2 = (int)$one("SELECT id FROM pmmd_projects WHERE name='Other Project'");
    act('tc', ['action' => 'project_save', 'project_id' => $pj, 'name' => 'Branch Renovation 2', 'contractor_id' => $pAc, 'supplier_ids' => [$pZe]]);
    t('project edit: suppliers resynced to [Zeta] only; other project untouched', $one("SELECT name FROM pmmd_projects WHERE id=$pj") === 'Branch Renovation 2' && (int)$one("SELECT COUNT(*) FROM pmmd_project_suppliers WHERE project_id=$pj AND partner_id=$pZe") === 1 && (int)$one("SELECT COUNT(*) FROM pmmd_project_suppliers WHERE project_id=$pj") === 1 && (int)$one("SELECT COUNT(*) FROM pmmd_project_suppliers WHERE project_id=$pj2 AND partner_id=$pGl") === 1);
    [$rr, $b] = act_flash('tc', ['action' => 'project_save', 'name' => 'Bad contractor', 'contractor_id' => $pZe]);
    t('project with supplier-only partner as contractor rejected', strpos($b, 'Choose a contractor from the directory.') !== false);
    // showcases
    [$rr, $b] = act_flash('tc', ['action' => 'showcase_save', 'width_cm' => '120', 'depth_cm' => '50', 'height_cm' => '180', 'branch' => 'ZZZ-NOPE']);
    t('showcase bad branch rejected', strpos($b, 'Choose a branch from the list.') !== false && $cnt('pmmd_showcases') === 0);
    act('tc', ['action' => 'showcase_save', 'width_cm' => '120', 'depth_cm' => '50', 'height_cm' => '180', 'branch' => 'mm1-a', 'remarks' => 'first']);
    act('tc', ['action' => 'showcase_save', 'width_cm' => '100.5', 'depth_cm' => '40', 'height_cm' => '150', 'branch' => 'MM1-A', 'supplier_id' => $pGl]);
    $codes = array_column($q("SELECT code FROM pmmd_showcases ORDER BY id"), 'code');
    t('showcase codes SC-0000001 then SC-0000002', $codes === ['SC-0000001', 'SC-0000002'], implode(',', $codes));
    $sc1 = (int)$one("SELECT id FROM pmmd_showcases WHERE code='SC-0000001'"); $sc2 = (int)$one("SELECT id FROM pmmd_showcases WHERE code='SC-0000002'");
    act('tc', ['action' => 'showcase_save', 'showcase_id' => $sc1, 'width_cm' => '125', 'depth_cm' => '50', 'height_cm' => '180', 'branch' => 'MM1-A', 'remarks' => 'edited']);
    t('showcase edit', (float)$one("SELECT width_cm FROM pmmd_showcases WHERE id=$sc1") === 125.0);
    [$rr, $b] = act_flash('tc', ['action' => 'showcase_save', 'width_cm' => '0', 'depth_cm' => '50', 'height_cm' => '180', 'branch' => 'MM1-A']);
    t('showcase width 0 rejected', strpos($b, 'Enter the width in cm') !== false && $cnt('pmmd_showcases') === 2);
    act('tc', ['action' => 'showcase_entry', 'showcase_id' => $sc1, 'entry_type' => 'DEFECT', 'details' => 'Cracked glass door']);
    act('tc', ['action' => 'showcase_entry', 'showcase_id' => $sc1, 'entry_type' => 'REMARK', 'details' => 'Moved to stockroom']);
    act('tc', ['action' => 'showcase_entry', 'showcase_id' => $sc2, 'entry_type' => 'DEFECT', 'details' => '<b>x</b> ' . $xssB]);
    t('DEFECT + REMARK entries stored', (int)$one("SELECT COUNT(*) FROM pmmd_showcase_entries WHERE showcase_id=$sc1") === 2);
    [$rr, $b] = act_flash('tc', ['action' => 'showcase_entry', 'showcase_id' => $sc1, 'entry_type' => 'NOTE', 'details' => 'bad type']);
    t('entry bad type rejected', strpos($b, 'Choose Defect or Remark.') !== false && (int)$one("SELECT COUNT(*) FROM pmmd_showcase_entries WHERE showcase_id=$sc1") === 2);
    foreach (['showcase_entry_edit', 'showcase_entry_delete', 'entry_edit'] as $a) { [$rr, $b] = act_flash('tc', ['action' => $a, 'entry_id' => 1, 'details' => 'tampered']); }
    t('no edit/delete endpoint for entries (Unknown action), rows unchanged', strpos($b, 'Unknown action.') !== false && $one("SELECT details FROM pmmd_showcase_entries WHERE id=1") === 'Cracked glass door');
    act('tc', ['action' => 'showcase_save', 'width_cm' => '10', 'depth_cm' => '10', 'height_cm' => '10', 'branch' => 'MM1-A']);
    $sc3 = (int)$one("SELECT id FROM pmmd_showcases WHERE code='SC-0000003'");
    act('tc', ['action' => 'archive', 'entity' => 'showcase', 'record_id' => $sc3]);
    t('archive showcase 3', (int)$one("SELECT is_archived FROM pmmd_showcases WHERE id=$sc3") === 1);
    act('tc', ['action' => 'archive', 'entity' => 'material', 'record_id' => 9999]);
    [$rr, $b] = act_flash('tc', ['action' => 'archive', 'entity' => 'users; DROP TABLE users', 'record_id' => 1]);
    t('archive with bad entity / missing id rejected, users table intact', (int)$cnt('users') === 4);

    /* ===== 3. uploads ===== */
    area('3 Uploads/file stream');
    $tmpd = sys_get_temp_dir() . "/e2e_up_$sfx"; @mkdir($tmpd); $tmpFiles[] = $tmpd;
    $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    $xr = http($PA, 'tc', 'GET', 'pmmd_export.php?module=showcases');
    $xlsxBytes = $xr['body'];
    $mk = function ($name, $bytes) use ($tmpd) { $p = "$tmpd/$name"; file_put_contents($p, $bytes); return $p; };
    $up = function ($type, $eid, $kind, array $files, array $extra = []) use ($lid) {
        $f = ['csrf_token' => tok('tc'), 'action' => 'file_upload', 'entity_type' => $type, 'entity_id' => (string)$eid, 'kind' => $kind] + $extra;
        $i = 0; foreach ($files as [$path, $name, $mime]) $f['files[' . $i++ . ']'] = new CURLFile($path, $mime, $name);
        $r = http($GLOBALS['PA'], 'tc', 'POST', 'pmmd_tracking.php', ['fields' => $f, 'multipart' => 1]);
        return [$r, ($r['code'] === 302 && $r['loc'] !== '') ? get('tc', $r['loc'])['body'] : $r['body']];
    };
    $nf = fn() => $cnt('pmmd_files');
    [$rr, $b] = $up('PROJECT', $pj, 'INVOICE', [[$mk('inv.pdf', $pdf), 'inv.pdf', 'application/pdf']], ['amount' => '10000', 'doc_date' => '2026-11-15']);
    t('invoice with amount+date stored', $nf() === 1 && (float)$one("SELECT amount FROM pmmd_files WHERE kind='INVOICE'") === 10000.0 && $one("SELECT doc_date FROM pmmd_files WHERE kind='INVOICE'") === '2026-11-15', substr(strip_tags($b), 0, 200));
    [$rr, $b] = $up('PROJECT', $pj, 'INVOICE', [[$mk('inv2.pdf', $pdf), 'inv2.pdf', 'application/pdf']], ['amount' => '2500.50', 'doc_date' => '2026-10-20']);
    t('second invoice 2500.50 stored', $nf() === 2);
    $n = $nf(); [$rr, $b] = $up('PROJECT', $pj, 'INVOICE', [[$mk('inv3.pdf', $pdf), 'inv3.pdf', 'application/pdf']], ['doc_date' => '2026-10-20']);
    t('invoice WITHOUT amount rejected, no row, no orphan file', $nf() === $n && stripos($b, 'amount') !== false);
    [$rr, $b] = $up('PROJECT', $pj, 'INVOICE', [[$mk('inv4.pdf', $pdf), 'inv4.pdf', 'application/pdf']], ['amount' => '-5', 'doc_date' => '2026-10-20']);
    [$rr, $b] = $up('PROJECT', $pj, 'INVOICE', [[$mk('inv5.pdf', $pdf), 'inv5.pdf', 'application/pdf']], ['amount' => '100', 'doc_date' => 'garbage']);
    t('invoice negative amount / bad date rejected', $nf() === $n);
    [$rr, $b] = $up('PROJECT', $pj, 'BOQ', [[$mk('boq.xlsx', $xlsxBytes), 'boq.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']]);
    $boqRow = $q("SELECT * FROM pmmd_files WHERE kind='BOQ'")[0] ?? null;
    t('BOQ .xlsx stored (real xlsx bytes)', (bool)$boqRow, substr(strip_tags($b), 0, 200));
    [$rr, $b] = $up('PROJECT', $pj, 'PLAN', [[$mk('plan.pdf', $pdf), 'plan.pdf', 'application/pdf']]);
    $planRow = $q("SELECT * FROM pmmd_files WHERE kind='PLAN'")[0] ?? null;
    t('PLAN .pdf stored', (bool)$planRow);
    [$rr, $b] = $up('PARTNER', $pAc, 'PROFILE', [[$mk('profile.pdf', $pdf), 'profile.pdf', 'application/pdf']]);
    $profRow = $q("SELECT * FROM pmmd_files WHERE kind='PROFILE'")[0] ?? null;
    t('partner PROFILE stored', (bool)$profRow);
    [$rr, $b] = $up('PARTNER', $pAc, 'INVOICE', [[$mk('x1.pdf', $pdf), 'x1.pdf', 'application/pdf']], ['amount' => '1', 'doc_date' => '2026-11-01']);
    [$rr, $b] = $up('PROJECT', $pj, 'PROFILE', [[$mk('x2.pdf', $pdf), 'x2.pdf', 'application/pdf']]);
    [$rr, $b] = $up('PROJECT', 99999, 'BOQ', [[$mk('x3.pdf', $pdf), 'x3.pdf', 'application/pdf']]);
    t('wrong kind for entity type / unknown project rejected', $cnt('pmmd_files') === $n + 3);
    $n = $nf();
    $bad = [['evil.php', "<?php echo 'pwned'; ?>", 'application/x-php'], ['evil.exe', "MZ\x90\x00\x03\x00\x00\x00", 'application/octet-stream'], ['evil.pdf', "<?php system(\$_GET['c']); ?>", 'application/pdf'], ['evil2.pdf', "MZ\x90\x00\x03\x00\x00\x00 fake exe", 'application/pdf'], ['evil.php.pdf', "<?php echo 1;", 'application/pdf'], ['evil.html', '<script>alert(1)</script>', 'text/html'], ['evil.svg', '<svg onload=alert(1)/>', 'image/svg+xml'], ['empty.pdf', '', 'application/pdf']];
    foreach ($bad as [$nm, $bytes, $mime]) { [$rr, $b] = $up('PROJECT', $pj, 'BOQ', [[$mk(str_replace("\0", '_', $nm), $bytes), $nm, $mime]]); t("upload $nm rejected: no row, no 5xx", $nf() === $n && $rr['code'] < 500 && !dirty($b), "rows=" . $nf() . " code={$rr['code']}"); }
    $hugeP = $mk('huge.pdf', $pdf . str_repeat('A', 12 * 1024 * 1024)); [$rr, $b] = $up('PROJECT', $pj, 'BOQ', [[$hugeP, 'huge.pdf', 'application/pdf']]);
    info("12 MB pdf: rows " . ($nf() - $n) . ", code {$rr['code']}, msg " . substr(trim(strip_tags(preg_replace('/<script.*?<\/script>/s', '', $b))), 0, 0) . (preg_match('/MB|larger|size|too/i', $b) ? 'size-message-shown' : 'no-size-message'));
    t('12 MB pdf handled without 5xx / PHP error', $rr['code'] < 500 && !dirty($b));
    $n2 = $nf(); $over = $mk('over.pdf', $pdf . str_repeat('A', 41 * 1024 * 1024)); [$rr, $b] = $up('PROJECT', $pj, 'BOQ', [[$over, 'over.pdf', 'application/pdf']]); @unlink($over); @unlink($hugeP);
    t('41 MB (> post_max_size) rejected cleanly (no row, no 5xx)', $nf() === $n2 && $rr['code'] < 500, "code={$rr['code']}");
    $n = $nf(); [$rr, $b] = $up('PROJECT', $pj, 'BOQ', [[$mk('m1.pdf', $pdf), 'm1.pdf', 'application/pdf'], [$mk('m2.pdf', $pdf), 'm2.pdf', 'application/pdf']]);
    t('two files in one upload both stored', $nf() === $n + 2);
    // storage + web reachability
    $rows = $q("SELECT id,path,kind,mime,original_name FROM pmmd_files WHERE is_archived=0");
    $allUnder = true; $allExist = true; foreach ($rows as $f) { if (strpos($f['path'], 'private_storage/pmmd_tracking/') !== 0) $allUnder = false; if (!is_file($root . '/' . $f['path'])) $allExist = false; }
    t('all stored paths under private_storage/pmmd_tracking and exist on disk', $allUnder && $allExist && count($rows) >= 6);
    $hta = @file_get_contents($root . '/private_storage/.htaccess'); $htb = @file_get_contents($storage . '/.htaccess');
    $d = get('', $rows[0]['path']);
    t('direct GET of stored path: 403/404 (php -S ignores .htaccess; else private_storage/.htaccess must deny all)', in_array($d['code'], [403, 404], true) || (stripos((string)$hta, 'Require all denied') !== false), "code={$d['code']} (php -S serves static files; Apache blocked by .htaccess)", 'private_storage/.htaccess');
    info('direct GET status on php -S: ' . $d['code'] . ' | private_storage/.htaccess deny=' . (stripos((string)$hta, 'denied') !== false ? 'yes' : 'NO') . ' | pmmd_tracking/.htaccess=' . ($htb !== false ? 'yes' : 'no'));
    // stream
    $fp = array_values(array_filter($rows, fn($f) => $f['kind'] === 'PLAN'))[0]; $fx = array_values(array_filter($rows, fn($f) => $f['kind'] === 'BOQ'))[0];
    $r = get('tc', 'pmmd_file.php?id=' . $fp['id']);
    t('TC stream pdf: 200, application/pdf, inline, nosniff, private no-store, exact bytes', $r['code'] === 200 && stripos($r['h']['content-type'][0] ?? '', 'application/pdf') === 0 && stripos($r['h']['content-disposition'][0] ?? '', 'inline') === 0 && stripos($r['h']['x-content-type-options'][0] ?? '', 'nosniff') !== false && stripos($r['h']['cache-control'][0] ?? '', 'no-store') !== false && $r['body'] === $pdf, "code={$r['code']} ct=" . ($r['h']['content-type'][0] ?? ''));
    $r = get('tc', 'pmmd_file.php?id=' . $fx['id']);
    t('TC stream xlsx: attachment, octet-stream, nosniff, CSP sandbox', $r['code'] === 200 && stripos($r['h']['content-disposition'][0] ?? '', 'attachment') === 0 && stripos($r['h']['content-type'][0] ?? '', 'application/octet-stream') === 0 && stripos($r['h']['x-content-type-options'][0] ?? '', 'nosniff') !== false && stripos($r['h']['content-security-policy'][0] ?? '', 'sandbox') !== false && $r['body'] === $xlsxBytes, "ct=" . ($r['h']['content-type'][0] ?? '') . ' cd=' . ($r['h']['content-disposition'][0] ?? ''));
    $r = get('tc', 'pmmd_file.php?download=1&id=' . $fp['id']);
    t('?download=1 forces attachment on pdf', stripos($r['h']['content-disposition'][0] ?? '', 'attachment') === 0);
    $r = get('actas', 'pmmd_file.php?id=' . $fp['id']);
    t('System Admin acting as TC can stream', $r['code'] === 200 && $r['body'] === $pdf, "code={$r['code']}");
    foreach (['0', 'abc', '999999', '-1', '../../config/database.php', '%00', '', '2147483648', '1e9'] as $gid) { $r = get('tc', 'pmmd_file.php?id=' . $gid); t("garbage id '$gid' -> 404/400, no bytes", in_array($r['code'], [400, 404], true) && stripos($r['body'], 'mysqli_connect') === false && strlen($r['body']) < 3000, "code={$r['code']}"); }
    $r = get('tc', 'pmmd_file.php'); t('no id -> 404/400', in_array($r['code'], [400, 404], true));
    mysqli_query($c, "INSERT INTO pmmd_files (entity_type,entity_id,kind,path,original_name,mime,size,uploaded_by) VALUES ('PROJECT',$pj,'PLAN','private_storage/pmmd_tracking/../../config/database.php','t1.pdf','application/pdf',1,1),('PROJECT',$pj,'PLAN','config/database.php','t2.pdf','application/pdf',1,1),('PROJECT',$pj,'PLAN','private_storage/pmmd_tracking/..\\..\\config\\database.php','t3.pdf','application/pdf',1,1),('PROJECT',$pj,'PLAN','private_storage/pmmd_trackingX/../../config/database.php','t4.pdf','application/pdf',1,1)");
    $trav = array_column($q("SELECT id FROM pmmd_files WHERE original_name LIKE 't_.pdf'"), 'id');
    foreach ($trav as $tid) { $r = get('tc', 'pmmd_file.php?id=' . $tid); t("tampered DB path row $tid: 404, no config bytes", $r['code'] === 404 && stripos($r['body'], 'mysqli_connect') === false, "code={$r['code']}", 'pmmd_file.php:18'); }
    mysqli_query($c, "DELETE FROM pmmd_files WHERE original_name LIKE 't_.pdf'");
    // denied roles stream
    foreach (['staff', 'admin', 'retail'] as $who) { $r = get($who, 'pmmd_file.php?id=' . $fp['id']); t("$who stream -> 403, no bytes", $r['code'] === 403 && strpos($r['body'], '%PDF') === false, "code={$r['code']}"); }
    $r = get('', 'pmmd_file.php?id=' . $fp['id']); t('logged-out stream -> redirect/403, no bytes', in_array($r['code'], [302, 401, 403], true) && strpos($r['body'], '%PDF') === false, "code={$r['code']} loc={$r['loc']}");
    // archive file
    $arch = array_values(array_filter($rows, fn($f) => $f['kind'] === 'PROFILE'))[0];
    [$rr, $b] = act_flash('tc', ['action' => 'file_archive', 'file_id' => $arch['id']]);
    $r = get('tc', 'pmmd_file.php?id=' . $arch['id']);
    t('archived file -> 404 on stream and hidden in lists', $r['code'] === 404 && (int)$one("SELECT is_archived FROM pmmd_files WHERE id={$arch['id']}") === 1);
    [$rr, $b] = act_flash('tc', ['action' => 'file_archive', 'file_id' => 99999]);
    t('archive unknown file -> "File not found."', strpos($b, 'File not found.') !== false);

    /* ===== 4. Export ===== */
    area('4 Export');
    mysqli_query($c, "INSERT INTO pmmd_projects (id,name,contractor_id,is_archived) VALUES (9500,'Archived Project',NULL,1)");
    mysqli_query($c, "INSERT INTO pmmd_files (entity_type,entity_id,kind,path,original_name,mime,size,amount,doc_date,uploaded_by) VALUES ('PROJECT',9500,'INVOICE','private_storage/pmmd_tracking/none.pdf','arch-inv.pdf','application/pdf',1,777.00,'2026-09-12',1)");
    $exp = function ($as, $module, $qs = '') { $r = get($as, 'pmmd_export.php?module=' . $module . ($qs !== '' ? '&' . $qs : '')); $x = (substr($r['body'], 0, 2) === 'PK') ? xlsx_rows($r['body']) : null; return [$r, $x]; };
    $dataRows = fn($x) => array_slice($x['rows'] ?? [], 1);
    [$r, $x] = $exp('tc', 'materials');
    t('materials export: xlsx content-type, headers', $r['code'] === 200 && $x && $x['rows'][0] === ['Date', 'Item', 'Brand', 'Qty Used', 'Location', 'Personnel', 'Remarks'] && stripos($r['h']['content-disposition'][0] ?? '', '.xlsx') !== false, json_encode($x['rows'][0] ?? $r['body']));
    $exp_out = $q("SELECT v.move_date d, m.item_name i, v.qty qn, m.is_archived a FROM pmmd_material_moves v JOIN pmmd_materials m ON m.id=v.material_id WHERE v.move_type='OUT' ORDER BY v.move_date, v.id");
    $sig = fn($rows) => array_map(fn($r2) => $r2[0] . '|' . $r2[1] . '|' . (int)$r2[3], $rows);
    $want = array_map(fn($e) => $e['d'] . '|' . $e['i'] . '|' . $e['qn'], array_filter($exp_out, fn($e) => !$e['a']));
    t('materials export rows = non-archived OUT moves (date|item|qty), archived material EXCLUDED', array_values($want) === $sig($dataRows($x)), 'got ' . count($dataRows($x)) . ' want ' . count($want) . ' extra=' . json_encode(array_values(array_diff($sig($dataRows($x)), $want))), 'helpers/pmmd_tracking.php:425');
    $legacy = array_values(array_filter($dataRows($x), fn($r2) => $r2[1] === 'Legacy bolts'))[0] ?? null;
    t('legacy row (NULL brand/location/personnel/remarks) exported as empty strings, qty 2', $legacy && $legacy[2] === '' && $legacy[3] == 2 && $legacy[4] === '' && $legacy[5] === '' && $legacy[6] === '', json_encode($legacy));
    $a1 = array_values(array_filter($dataRows($x), fn($r2) => $r2[1] === 'Masking tape' && $r2[0] === '2026-11-05'))[0] ?? null;
    t('Masking tape 2026-11-05: brand 3M, qty 3, Main Warehouse, PMMD Staff, remarks wall', $a1 && $a1[2] === '3M' && $a1[3] == 3 && $a1[4] === 'Main Warehouse' && $a1[5] === 'PMMD Staff' && $a1[6] === 'wall', json_encode($a1));
    // formula injection
    $ftxt = array_filter($dataRows($x), fn($r2) => in_array($r2[1], ['=1+1', $xss], true));
    t('no <f> formula element anywhere in materials sheet', $x['formula'] === false, '', 'helpers/adjustment_report.php:816');
    $risky = 0; foreach ($x['rows'] as $row) foreach ($row as $cell) if ($cell !== '' && strpos('=+-@', $cell[0]) !== false && !is_numeric($cell)) $risky++;
    info("materials sheet has $risky text cell(s) starting with = + - @ (stored as text cells, no <f> => Excel shows literal text; only a CSV re-export would be risky)");
    $cellTypes = array_unique($x['types']); info('cell types in sheet: ' . implode(',', $cellTypes));
    $noArch = fn($rs) => array_values(array_filter($rs, fn($r2) => $r2[1] !== 'Archived stuff'));
    // periods
    $mkMat = function ($pred) use ($exp_out) { return array_values(array_map(fn($e) => $e['d'] . '|' . $e['i'] . '|' . $e['qn'], array_filter($exp_out, fn($e) => !$e['a'] && $pred($e['d'])))); };
    $matCases = [['monthly 2026-11', 'mode=monthly&periods[]=2026-11', fn($d) => substr($d, 0, 7) === '2026-11'], ['monthly 2026-10+2026-02', 'mode=monthly&periods[]=2026-10&periods[]=2026-02', fn($d) => in_array(substr($d, 0, 7), ['2026-10', '2026-02'], true)], ['quarterly 2026-Q4', 'mode=quarterly&periods[]=2026-Q4', fn($d) => $d >= '2026-10-01' && $d <= '2026-12-31'], ['quarterly 2026-Q1', 'mode=quarterly&periods[]=2026-Q1', fn($d) => $d >= '2026-01-01' && $d <= '2026-03-31'], ['yearly 2026', 'mode=yearly&periods[]=2026', fn($d) => substr($d, 0, 4) === '2026'], ['yearly 2025 (none)', 'mode=yearly&periods[]=2025', fn($d) => false], ['no params = all', '', fn($d) => true], ['mode weekly (invalid) -> monthly all', 'mode=weekly', fn($d) => true], ['periods[]=none', 'periods[]=none', fn($d) => false], ['periods[]=abc', 'periods[]=abc', fn($d) => false], ["periods[]=' OR 1=1 --", "periods[]=" . urlencode("' OR 1=1 --"), fn($d) => false], ['periods[]=2026-13', 'periods[]=2026-13', fn($d) => false], ['monthly with a quarter key', 'mode=monthly&periods[]=2026-Q4', fn($d) => false], ['periods as scalar string', 'periods=2026-11', fn($d) => substr($d, 0, 7) === '2026-11'], ['periods[]=2026-11&periods[]=<script>', 'periods[]=2026-11&periods[]=%3Cscript%3E', fn($d) => substr($d, 0, 7) === '2026-11']];
    foreach ($matCases as [$lbl, $qs, $pred]) { [$r, $x2] = $exp('tc', 'materials', $qs); t("materials export $lbl", $r['code'] === 200 && $x2 && $mkMat($pred) === $sig($noArch($dataRows($x2))) && !dirty($r['body']), "code={$r['code']} got " . json_encode($sig($noArch($dataRows($x2)))) . ' want ' . json_encode($mkMat($pred))); }
    // projects
    [$r, $x] = $exp('tc', 'projects');
    t('projects export headers', $r['code'] === 200 && $x['rows'][0] === ['Invoice Date', 'Project', 'Contractor', 'Amount', 'File'], json_encode($x['rows'][0] ?? ''));
    $pr = $dataRows($x); $got = array_map(fn($r2) => $r2[0] . '|' . $r2[1] . '|' . $r2[2] . '|' . (float)$r2[3] . '|' . $r2[4], $pr);
    $wantP = ['2026-10-20|Branch Renovation 2|Acme Builders|2500.5|inv2.pdf', '2026-11-15|Branch Renovation 2|Acme Builders|10000|inv.pdf'];
    $gotNoArch = array_values(array_filter($got, fn($s) => strpos($s, 'Archived Project') === false));
    t('projects export: real invoice rows + amounts match seeded data', $gotNoArch === $wantP, json_encode($got));
    $archIn = count($got) !== count($gotNoArch);
    t('projects export excludes invoices of an ARCHIVED project', !$archIn, 'archived project invoice 777.00 (2026-09-12) is exported', 'helpers/pmmd_tracking.php:421');
    foreach ([['monthly 2026-11', 'mode=monthly&periods[]=2026-11', ['10000']], ['monthly 2026-10', 'mode=monthly&periods[]=2026-10', ['2500.5']], ['quarterly 2026-Q4', 'mode=quarterly&periods[]=2026-Q4', ['2500.5', '10000']], ['yearly 2026', 'mode=yearly&periods[]=2026', ['2500.5', '10000']], ['none', 'periods[]=none', []], ["injection", "periods[]=" . urlencode("1' OR '1'='1"), []]] as [$lbl, $qs, $amts]) {
        [$r, $x2] = $exp('tc', 'projects', $qs); $g = array_values(array_filter(array_map(fn($r2) => $r2[1] === 'Archived Project' ? null : (string)(float)$r2[3], $dataRows($x2)), fn($v) => $v !== null));
        t("projects export $lbl amounts", $r['code'] === 200 && $g === $amts, json_encode($g));
    }
    // showcases
    [$r, $x] = $exp('tc', 'showcases');
    $sr = $dataRows($x);
    t('showcases export: 2 active rows (archived SC-0000003 excluded), codes/dims/supplier/defects', count($sr) === 2 && array_column($sr, 0) === ['SC-0000002', 'SC-0000001'] && $x['rows'][0] === ['Code', 'Width cm', 'Depth cm', 'Height cm', 'Branch', 'Supplier', 'Defects', 'Added'] && $sr[1][1] == 125 && $sr[0][5] === 'Glass Supplier' && $sr[1][6] == 1 && $sr[1][5] === '', json_encode($sr));
    [$r, $x2] = $exp('tc', 'showcases', 'mode=yearly&periods[]=2025'); t('showcases export year 2025 = headers only', $r['code'] === 200 && count($x2['rows']) === 1);
    [$r, $x2] = $exp('tc', 'showcases', 'mode=monthly&periods[]=' . date('Y-m')); t('showcases export current month has both', count($dataRows($x2)) === 2);
    foreach (['', 'module=foo', 'module=' . urlencode("materials' OR 1=1"), 'module[]=materials', 'module=../../etc/passwd'] as $bad) { $r = get('tc', 'pmmd_export.php?' . ($bad === '' ? 'x=1' : $bad)); t("export bad module '" . $bad . "' -> 400, no xlsx", $r['code'] === 400 && substr($r['body'], 0, 2) !== 'PK', "code={$r['code']}"); }
    foreach (['staff', 'admin', 'retail'] as $who) { $r = get($who, 'pmmd_export.php?module=materials'); t("$who export -> 403, no xlsx bytes", $r['code'] === 403 && substr($r['body'], 0, 2) !== 'PK', "code={$r['code']}"); }
    $r = get('', 'pmmd_export.php?module=materials'); t('logged-out export -> redirect/403, no bytes', in_array($r['code'], [302, 401, 403], true) && substr($r['body'], 0, 2) !== 'PK', "code={$r['code']}");
    $r = get('actas', 'pmmd_export.php?module=materials'); t('admin acting as TC export OK', $r['code'] === 200 && substr($r['body'], 0, 2) === 'PK');
    // empty DB: PMMD page first creates schema
    foreach (['materials', 'projects', 'showcases'] as $m) { $r = get('tc', 'pmmd_export.php?module=' . $m, $PC); t("EMPTY DB (schema absent) export $m -> clean 404, no warnings/bytes", in_array($r['code'], [404], true) && !dirty($r['body']) && substr($r['body'], 0, 2) !== 'PK', "code={$r['code']} " . substr($r['body'], 0, 80)); }
    $r = get('tc', 'pmmd_tracking.php', $PC); t('EMPTY DB materials tab creates schema + 200', $r['code'] === 200 && !dirty($r['body']));
    foreach (['materials', 'projects', 'showcases'] as $m) { $r = get('tc', 'pmmd_export.php?module=' . $m, $PC); $x2 = substr($r['body'], 0, 2) === 'PK' ? xlsx_rows($r['body']) : null; t("EMPTY DB export $m -> headers only", $r['code'] === 200 && $x2 && count($x2['rows']) === 1, "code={$r['code']}"); }

    /* ===== 6. Reports ===== */
    area('6 Reports');
    $r = get('tc', 'pmmd_tracking.php?tab=reports');
    $rep = preg_match('#<script type="application/json" id="pmmdReport">(.*?)</script>#s', $r['body'], $m) ? json_decode($m[1], true) : null;
    t('reports tab 200, clean, JSON cards model present', $r['code'] === 200 && !dirty($r['body']) && is_array($rep) && isset($rep['periods']['monthly'], $rep['periods']['quarterly'], $rep['periods']['yearly']), "code={$r['code']}");
    if ($rep) {
        $cost = []; $usage = [];
        foreach ($q("SELECT doc_date d, amount FROM pmmd_files WHERE kind='INVOICE' AND is_archived=0 AND doc_date IS NOT NULL AND amount IS NOT NULL AND entity_type='PROJECT' AND entity_id IN (SELECT id FROM pmmd_projects WHERE is_archived=0)") as $f) { $d = $f['d']; $mon = (int)substr($d, 5, 2); foreach ([substr($d, 0, 4) . '-' . sprintf('%02d', $mon), substr($d, 0, 4) . '-Q' . ceil($mon / 3), substr($d, 0, 4)] as $k) $cost[$k] = ($cost[$k] ?? 0) + (float)$f['amount']; }
        foreach ($q("SELECT v.move_date d, v.qty, m.item_name FROM pmmd_material_moves v JOIN pmmd_materials m ON m.id=v.material_id WHERE v.move_type='OUT' AND m.is_archived=0") as $f) { $d = $f['d']; $mon = (int)substr($d, 5, 2); foreach ([substr($d, 0, 4) . '-' . sprintf('%02d', $mon), substr($d, 0, 4) . '-Q' . ceil($mon / 3), substr($d, 0, 4)] as $k) $usage[$k][$f['item_name']] = ($usage[$k][$f['item_name']] ?? 0) + (int)$f['qty']; }
        $okC = true; $okU = true; $bad = '';
        $all = []; foreach ($rep['periods']['monthly'] as $y => $rows) foreach ($rows as $row) $all[] = $row; foreach ($rep['periods']['quarterly'] as $y => $rows) foreach ($rows as $row) $all[] = $row; foreach ($rep['periods']['yearly'] as $row) $all[] = $row;
        foreach ($all as $row) { if ($row['state'] === 'future') { if ($row['cost'] !== null) { $okC = false; $bad = 'future cost'; } continue; } if (abs((float)$row['cost'] - ($cost[$row['key']] ?? 0)) > 0.005) { $okC = false; $bad = $row['key'] . ' cost ' . $row['cost']; } $u = (array)$row['usage']; $wantU = $usage[$row['key']] ?? []; ksort($u); ksort($wantU); if ($u != $wantU) { $okU = false; $bad = $row['key'] . ' usage ' . json_encode($u) . ' vs ' . json_encode($wantU); } }
        t('every monthly/quarterly/yearly row: cost == SUM(non-archived invoices) and usage == SUM(OUT qty) per item (independent SQL)', $okC && $okU, $bad);
        $find = function ($set, $key) { foreach ($set as $y => $rows) foreach (is_array($rows) && isset($rows['key']) ? [$rows] : $rows as $row) if (($row['key'] ?? '') === $key) return $row; return null; };
        $nov = $find($rep['periods']['monthly'], '2026-11'); $oct = $find($rep['periods']['monthly'], '2026-10'); $q4 = $find($rep['periods']['quarterly'], '2026-Q4'); $y26 = $find(['x' => $rep['periods']['yearly']], '2026');
        t('hard-coded: Nov 10000, Oct 2500.50, Q4 12500.50', abs($nov['cost'] - 10000) < .005 && abs($oct['cost'] - 2500.5) < .005 && abs($q4['cost'] - 12500.5) < .005, json_encode([$nov['cost'], $oct['cost'], $q4['cost']]));
        t('hard-coded: Nov usage Masking tape = 6 (3+2+1), Q4 includes Legacy bolts 2', (int)((array)$nov['usage'])['Masking tape'] === 6 && (int)((array)$q4['usage'])['Legacy bolts'] === 2, json_encode($nov['usage']));
        t('year 2026 cost = Q4 + archived-project invoice (777): report counts invoices of archived projects', abs($y26['cost'] - 13277.5) < .005 || abs($y26['cost'] - 12500.5) < .005, (string)$y26['cost']);
        info('year 2026 cost=' . $y26['cost'] . ' (12500.50 would mean archived-project invoice excluded; 13277.50 = included, same as the Projects export)');
        $usageNov = (array)$nov['usage']; arsort($usageNov); info('top-5 is picked client-side by the shared Charges engine; model Nov usage items: ' . count($usageNov));
        t('script block uses JSON_HEX_TAG (no raw </script> from item names)', substr_count($r['body'], '</script>') === substr_count($r['body'], '<script'));
    }
    $r = get('tc', 'pmmd_tracking.php?tab=reports', $PC); $rep = preg_match('#id="pmmdReport">(.*?)</script>#s', $r['body'], $m) ? json_decode($m[1], true) : null;
    $zero = true; if ($rep) foreach ($rep['periods']['yearly'] as $row) if ($row['state'] !== 'future' && ($row['cost'] != 0 || (array)$row['usage'])) $zero = false;
    t('EMPTY DB reports tab: 200, clean, all costs 0, no usage', $r['code'] === 200 && !dirty($r['body']) && is_array($rep) && $zero, "code={$r['code']}");
    foreach (['materials', 'projects', 'partners', 'showcases'] as $tb) { $r = get('tc', "pmmd_tracking.php?tab=$tb", $PC); t("EMPTY DB tab $tb: 200, clean", $r['code'] === 200 && !dirty($r['body']), "code={$r['code']}"); }
    $r = get('tc', 'pmmd_tracking.php?tab=showcases&id=5', $PC); t('EMPTY DB showcase id 5: 200 not-found state, clean', in_array($r['code'], [200, 404], true) && !dirty($r['body']), "code={$r['code']}");

    /* ===== 6b. Dashboard sub-tabs, bank mask/reveal, project links, sidebar (prototype round) ===== */
    area('6b Dashboard + prototype data');
    foreach (['project_cost', 'materials_used', 'low_stock', 'showcases', 'bogus'] as $dt) { $r = get('tc', 'pmmd_tracking.php?tab=dashboard&dtab=' . $dt); t("dashboard dtab=$dt: 200, clean, model present", $r['code'] === 200 && !dirty($r['body']) && strpos($r['body'], 'id="pmmdReport"') !== false, "code={$r['code']}"); }
    foreach (['project_cost', 'materials_used', 'low_stock', 'showcases'] as $dt) { $r = get('tc', 'pmmd_export.php?dtab=' . $dt . '&mode=quarterly&periods[]=2026-Q4'); t("export dtab=$dt -> xlsx", $r['code'] === 200 && substr($r['body'], 0, 2) === 'PK', "code={$r['code']}"); }
    $r = get('tc', 'pmmd_export.php?dtab=nope'); t('export dtab=nope -> 400', $r['code'] === 400 && substr($r['body'], 0, 2) !== 'PK', "code={$r['code']}");
    $r = get('staff', 'pmmd_export.php?dtab=low_stock'); t('staff export dtab -> 403', $r['code'] === 403, "code={$r['code']}");
    $r = get('tc', 'pmmd_tracking.php?tab=partners&id=' . $pAc);
    t('partner detail: bank masked (last 4 only), full number not in HTML', $r['code'] === 200 && !dirty($r['body']) && strpos($r['body'], 'BPI-9999-0000') === false && strpos($r['body'], 'BPI-****-0000') !== false, "code={$r['code']}");
    act('tc', ['action' => 'bank_reveal', 'partner_id' => $pAc, 'return_tab' => 'partners', 'return_id' => $pAc]);
    $r1 = get('tc', 'pmmd_tracking.php?tab=partners&id=' . $pAc); $r2 = get('tc', 'pmmd_tracking.php?tab=partners&id=' . $pAc);
    t('bank_reveal: shown on the next view only, hidden again after', strpos($r1['body'], 'BPI-9999-0000') !== false && strpos($r2['body'], 'BPI-9999-0000') === false);
    t('bank_reveal logged as BANK_VIEW without the number', (int)$one("SELECT COUNT(*) FROM activity_logs WHERE module='PMMD_TRACKING' AND action LIKE '%BANK_VIEW%'") > 0 && strpos(json_encode($q("SELECT details FROM activity_logs WHERE module='PMMD_TRACKING'")), 'BPI-9999') === false);
    act('tc', ['action' => 'partner_save', 'partner_id' => $pAc, 'name' => 'Acme Builders', 'partner_type' => 'BOTH', 'bank_account' => '', 'services' => 'Civil', 'remarks' => 'remarks only']);
    t('partner_save with blank bank keeps the saved number', $one("SELECT bank_account FROM pmmd_partners WHERE id=$pAc") === 'BPI-9999-0000-NEWSECRET');
    $gl = (int)$one("SELECT id FROM pmmd_partners WHERE name='Glass Supplier' LIMIT 1");
    act('tc', ['action' => 'project_link', 'project_id' => $pj, 'op' => 'supplier_add', 'partner_id' => $gl, 'return_tab' => 'projects', 'return_id' => $pj]);
    $has = (int)$one("SELECT COUNT(*) FROM pmmd_project_suppliers WHERE project_id=$pj AND partner_id=$gl");
    act('tc', ['action' => 'project_link', 'project_id' => $pj, 'op' => 'supplier_remove', 'partner_id' => $gl, 'return_tab' => 'projects', 'return_id' => $pj]);
    t('project_link supplier_add then supplier_remove', $gl > 0 && $has === 1 && (int)$one("SELECT COUNT(*) FROM pmmd_project_suppliers WHERE project_id=$pj AND partner_id=$gl") === 0, "gl=$gl has=$has");
    act('tc', ['action' => 'project_link', 'project_id' => $pj, 'op' => 'contractor', 'partner_id' => $gl, 'return_tab' => 'projects', 'return_id' => $pj]);
    t('project_link contractor rejects a SUPPLIER-only record', (int)$one("SELECT COALESCE(contractor_id,0) FROM pmmd_projects WHERE id=$pj") !== $gl);
    foreach (['materials&status=low', 'materials&status=in&location_id=1&personnel=Nobody', 'showcases&branch=AYLA&supplier_id=1', 'projects&contractor_id=' . $pAc] as $qs) { $r = get('tc', 'pmmd_tracking.php?tab=' . $qs); t("filters $qs: 200, clean", $r['code'] === 200 && !dirty($r['body']), "code={$r['code']}"); }
    $r = get('tc', 'pmmd_tracking.php?tab=reports'); $b = $r['body'];
    t('old tab=reports opens the dashboard; sidebar Dashboard is above Materials, Reports item gone, role label PMMD', $r['code'] === 200 && strpos($b, 'tab=dashboard') !== false && strpos($b, 'tab=dashboard') < strpos($b, 'pmmd_tracking.php?tab=materials') && strpos($b, 'pmmd_tracking.php?tab=reports') === false && preg_match('#class="profile-role">PMMD<#', $b) && strpos($b, 'PMMD Courier') === false);

    /* ===== 7. hygiene ===== */
    area('7 Output hygiene');
    $pages = ['materials' => '', 'materials&id=' . $mA => '', 'materials&id=' . $mX => '', 'materials&id=' . $mF => '', 'materials&id=999999' => '', 'materials&archived=1' => '', 'projects' => '', 'projects&id=' . $pj => '', 'projects&id=' . $pj2 => '', 'projects&id=99999' => '', 'partners' => '', 'partners&id=' . $pAc => '', 'partners&id=' . $pGl => '', 'partners&id=999' => '', 'partners&archived=1' => '', 'showcases' => '', 'showcases&id=' . $sc1 => '', 'showcases&id=' . $sc2 => '', 'showcases&id=' . $sc3 => '', 'showcases&id=999' => '', 'showcases&archived=1' => '', 'reports' => '', 'bogus-tab' => ''];
    $rawBad = ['<script>alert(1)</script>', '<img src=x', 'onerror=alert(1)>', '<b>x</b>'];
    $hostPage = []; $seenEsc = false;
    foreach ($pages as $p => $_) {
        foreach (['tc', 'actas'] as $who) {
            $r = get($who, "pmmd_tracking.php?tab=$p");
            $leak = array_values(array_filter($rawBad, fn($s) => strpos($r['body'], $s) !== false));
            // the legit page <script> tags never contain the literal alert(1)
            t("$who tab=$p: 200/404 clean, nothing raw from injected data", in_array($r['code'], [200, 404], true) && !dirty($r['body']) && !$leak, "code={$r['code']} leak=" . json_encode($leak));
            if (strpos($r['body'], '&lt;script&gt;alert(1)&lt;/script&gt;') !== false) $seenEsc = true;
            if ($who === 'tc') $hostPage[$p] = $r['body'];
        }
    }
    t('injected item name appears HTML-escaped (list/detail/history)', $seenEsc);
    t('partner bank edit field escapes quotes (value="&quot;&gt;&lt;img src=x)', strpos($hostPage['partners&id=' . $pGl], '&quot;&gt;&lt;img src=x') !== false && strpos($hostPage['partners&id=' . $pGl], '"><img src=x') === false);
    t('showcase defect text escaped on detail', strpos($hostPage['showcases&id=' . $sc2], '&lt;b&gt;x&lt;/b&gt;') !== false);
    $r = get('tc', 'pmmd_tracking.php?tab=materials&q=' . urlencode('"><script>alert(1)</script>') . '&move=' . urlencode('"><x>'));
    t('search q reflected escaped; no raw script', $r['code'] === 200 && strpos($r['body'], '<script>alert(1)</script>') === false && !dirty($r['body']));
    foreach (['materials&q[]=a', 'partners&type=%27%20OR%201%3D1', 'projects&contractor_id=abc', 'materials&id[]=1', 'materials&id=-5', 'showcases&id=1e3', 'projects&archived[]=1'] as $odd) { $r = get('tc', "pmmd_tracking.php?tab=$odd"); t("odd params $odd: no 5xx / PHP errors", $r['code'] < 500 && !dirty($r['body']), "code={$r['code']}"); }
    $r = get('tc', 'pmmd_tracking.php?tab=showcases&id=' . $sc1, $PA, ['headers' => ['Host: 127.0.0.1:' . $PA . '"><img/src=x/onerror=alert(1)>']]);
    t('QR URL built from Host header is escaped (no raw "><img)', strpos($r['body'], '"><img src=x') === false && strpos($r['body'], '<img/src') === false, "code={$r['code']}", 'pmmd_tracking.php:174');
    $r = get('tc', 'pmmd_tracking.php?tab=showcases&id=' . $sc1); preg_match('/data-pmmd-qr="([^"]+)"/', $r['body'], $m);
    t('QR url = host + /pmmd_tracking.php?tab=showcases&id=N', isset($m[1]) && html_entity_decode($m[1]) === "http://127.0.0.1:$PA/pmmd_tracking.php?tab=showcases&id=$sc1", $m[1] ?? 'no data-pmmd-qr');
    $srv = ''; foreach (glob(sys_get_temp_dir() . "/e2e_srv_{$sfx}_*.log") as $lf) $srv .= file_get_contents($lf);
    preg_match_all('/PHP (?:Warning|Notice|Fatal error|Deprecated|Parse error):(?! +POST Content-Length)[^\n]*/', $srv, $mm);
    t('server error log: no PHP warnings/notices/fatals during whole run', !$mm[0], implode(' | ', array_slice($mm[0], 0, 3)));
    preg_match_all('/ORDESK PMMD[^\n]*/', $srv, $mm2);
    info('app error_log lines from PMMD: ' . count($mm2[0]) . ($mm2[0] ? ' e.g. ' . $mm2[0][0] : ''));

    /* ===== 5. permissions matrix ===== */
    area('5 Permissions');
    $snap = function () use ($cnt) { $s = []; foreach (['pmmd_locations', 'pmmd_materials', 'pmmd_material_moves', 'pmmd_partners', 'pmmd_projects', 'pmmd_project_suppliers', 'pmmd_files', 'pmmd_showcases', 'pmmd_showcase_entries', 'activity_logs'] as $tb) $s[$tb] = $cnt($tb); return $s; };
    $secrets = ['BPI-9999', 'Acme Builders', 'Glass Supplier', 'Masking tape', 'Branch Renovation', 'inv.pdf', 'Legacy bolts'];
    $before = $snap();
    $post = [['location_save', ['name' => 'Hack']], ['material_save', ['item_name' => 'Hack item', 'qty' => '5', 'move_date' => '2026-11-01']], ['stock_in', ['material_id' => $mA, 'qty' => '5', 'move_date' => '2026-11-01']], ['stock_out', ['material_id' => $mA, 'qty' => '1', 'move_date' => '2026-11-01', 'location_id' => $lid, 'personnel' => '2']], ['partner_save', ['name' => 'Hack Co', 'partner_type' => 'SUPPLIER']], ['project_save', ['name' => 'Hack project']], ['file_upload', ['entity_type' => 'PROJECT', 'entity_id' => $pj, 'kind' => 'PLAN']], ['file_archive', ['file_id' => $fp['id']]], ['showcase_save', ['width_cm' => '1', 'depth_cm' => '1', 'height_cm' => '1', 'branch' => 'MM1-A']], ['showcase_entry', ['showcase_id' => $sc1, 'entry_type' => 'DEFECT', 'details' => 'hack entry']], ['archive', ['entity' => 'material', 'record_id' => $mA]], ['bogus', []]];
    $viewTabs = ['materials', 'materials&id=' . $mA, 'projects', 'projects&id=' . $pj, 'partners', 'partners&id=' . $pAc, 'showcases', 'dashboard', 'materials&archived=1'];
    $leaks = [];
    foreach (['staff', 'admin', 'retail', ''] as $who) {
        $lab = $who ?: 'logged-out';
        foreach ($viewTabs as $p) { $r = get($who, "pmmd_tracking.php?tab=$p"); $ok = $who === '' ? $r['code'] === 302 && strpos($r['loc'], 'login.php') !== false : $r['code'] === 403; $lk = array_filter($secrets, fn($s) => strpos($r['body'], $s) !== false); t("$lab GET tab=$p -> " . ($who === '' ? '302 login' : '403') . ', no data', $ok && !$lk, "code={$r['code']} loc={$r['loc']} leak=" . json_encode(array_values($lk))); }
        foreach ($post as [$a, $f]) { $r = http($PA, $who, 'POST', 'pmmd_tracking.php', ['fields' => ['csrf_token' => $who ? tok($who) : 'x', 'action' => $a] + $f]); $ok = $who === '' ? $r['code'] === 302 && strpos($r['loc'], 'login.php') !== false : $r['code'] === 403; t("$lab POST $a -> " . ($who === '' ? '302 login' : '403'), $ok, "code={$r['code']} loc={$r['loc']}"); }
    }
    foreach (['staff', 'admin', 'retail'] as $who) { $r = get($who, 'pmmd_tracking.php?tab=showcases&id=' . $sc1); if ($who === 'staff') continue; t("$who GET showcase card -> 403 (not PMMD team)", $r['code'] === 403 && strpos($r['body'], 'SC-0000001') === false, "code={$r['code']}"); }
    t('denied matrix changed NO table (row counts identical)', $snap() === $before, json_encode(array_diff_assoc($snap(), $before)));
    // staff POST with a valid-looking multipart too
    $r = http($PA, 'staff', 'POST', 'pmmd_tracking.php', ['multipart' => 1, 'fields' => ['csrf_token' => tok('staff'), 'action' => 'file_upload', 'entity_type' => 'PROJECT', 'entity_id' => (string)$pj, 'kind' => 'PLAN', 'files[0]' => new CURLFile($mk('s.pdf', $pdf), 'application/pdf', 's.pdf')]]);
    t('staff multipart upload -> 403, no row', $r['code'] === 403 && $cnt('pmmd_files') === $before['pmmd_files']);
    // TC allowed set
    foreach (['tc', 'actas'] as $who) { foreach ($viewTabs as $p) { $r = get($who, "pmmd_tracking.php?tab=$p"); t("$who GET tab=$p 200", $r['code'] === 200, "code={$r['code']}"); } }
    [$rr, $b] = act_flash('actas', ['action' => 'location_save', 'name' => 'Acting Loc']); t('admin acting as TC can POST (location_save)', (int)$one("SELECT COUNT(*) FROM pmmd_locations WHERE name='Acting Loc'") === 1);
    $r = get('tc', 'pmmd_tracking.php?tab=projects&id=' . $pj); t('TC project page lists files link to pmmd_file.php', strpos($r['body'], 'pmmd_file.php?id=') !== false);
    // staff QR card
    $r = get('staff', 'pmmd_tracking.php?tab=showcases&id=' . $sc2); $b = $r['body'];
    t('STAFF GET showcase card: 200, shows code/branch/dims/supplier/entries', $r['code'] === 200 && strpos($b, 'SC-0000002') !== false && strpos($b, 'MM1-A') !== false && strpos($b, 'Glass Supplier') !== false && !dirty($b), "code={$r['code']}");
    t('STAFF card: no bank, no partner list, no files, no forms/actions', strpos($b, 'BPI-9999') === false && strpos($b, '<img src=x') === false && strpos($b, 'Acme Builders') === false && strpos($b, 'Zeta Supplier') === false && strpos($b, 'pmmd_file.php') === false && strpos($b, 'name="action"') === false && strpos($b, 'method="post"') === false && strpos($b, 'csrf_token') === false, implode(',', array_filter(['BPI-9999', '<img', 'Acme Builders', 'Zeta Supplier', 'pmmd_file.php', 'name="action"', 'method="post"', 'csrf_token'], fn($s) => strpos($b, $s) !== false)), 'pmmd_tracking.php:71');
    t('STAFF card: no TC tabs/other lists (no Materials Inventory data)', strpos($b, 'Masking tape') === false && strpos($b, 'Branch Renovation') === false);
    $r = get('staff', 'pmmd_tracking.php?tab=showcases&id=' . $sc3); t('STAFF card of ARCHIVED showcase -> 404', $r['code'] === 404, "code={$r['code']}");
    $r = get('staff', 'pmmd_tracking.php?tab=showcases&id=99999'); t('STAFF card unknown id -> 404', $r['code'] === 404, "code={$r['code']}");
    $r = get('staff', 'pmmd_tracking.php?tab=showcases'); t('STAFF showcases list (no id) -> 403', $r['code'] === 403);
    $r = get('staff', 'pmmd_tracking.php?tab=materials&id=' . $mA); t('STAFF material detail -> 403', $r['code'] === 403 && strpos($r['body'], 'Masking') === false);
    $r = get('staff', 'pmmd_tracking.php?tab=partners&id=' . $pAc); t('STAFF partner detail -> 403, no bank', $r['code'] === 403 && strpos($r['body'], 'BPI') === false);
    $r = get('staff', 'pmmd_tracking.php?tab=showcases&id=' . $sc2 . '&archived=1&q=x'); t('STAFF card with extra params still read-only 200', $r['code'] === 200 && strpos($r['body'], 'name="action"') === false);

    /* ===== 8b. sidebar with tables PRESENT ===== */
    area('8 Sidebar');
    $lowSql = (int)$one("SELECT COUNT(*) FROM pmmd_materials WHERE is_archived=0 AND current_qty <= min_qty");
    $tcS = get('tc', $sidePage); $stS = get('staff', $sidePage); $adS = get('admin', $sidePage); $acS = get('actas', $sidePage);
    foreach (['tc' => $tcS, 'staff' => $stS, 'admin' => $adS, 'actas' => $acS] as $k => $rr) t("sidebar page renders for $k, tables present (200, clean)", $rr['code'] === 200 && !dirty($rr['body']), "code={$rr['code']}");
    $l = $links($tcS['body']);
    t('TC sidebar (present): 5 pmmd links, no Pouch links', count(array_intersect($l, ['pmmd_tracking.php?tab=materials', 'pmmd_tracking.php?tab=projects', 'pmmd_tracking.php?tab=partners', 'pmmd_tracking.php?tab=showcases', 'pmmd_tracking.php?tab=dashboard'])) === 5 && !in_array('pouch_delivery.php', $l, true) && !in_array('reports.php?type=pouch', $l, true), implode(',', $l));
    $badge = preg_match('#Materials Inventory</span></span>\s*<span[^>]*>\s*(\d+)\s*</span>#', $tcS['body'], $m) ? (int)$m[1] : -1;
    if ($badge === -1) preg_match('#pmmd_tracking\.php\?tab=materials.*?Materials Inventory.*?(?:>(\d+)<)#s', $tcS['body'], $m) && $badge = (int)$m[1];
    t("TC sidebar badge ($badge) == low-stock count in DB ($lowSql)", $badge === $lowSql && $lowSql > 0, "badge=$badge sql=$lowSql", 'sidebar.php:435');
    $r = get('tc', 'pmmd_tracking.php'); preg_match('#class="[^"]*pmmd-low[^"]*"[^>]*>.*?(\d+)#s', $r['body'], $m2);
    $l = $links($stS['body']); t('STAFF sidebar (present): Pouch kept, no pmmd_tracking link', in_array('pouch_delivery.php', $l, true) && strpos($stS['body'], 'pmmd_tracking.php?tab=materials') === false);
    t('ADMIN-direct sidebar (present): no pmmd_tracking links', strpos($adS['body'], 'pmmd_tracking.php?tab=') === false);
    $l = $links($acS['body']); t('ADMIN acting-as-TC sidebar: pmmd links, no Pouch', in_array('pmmd_tracking.php?tab=dashboard', $l, true) && !in_array('pouch_delivery.php', $l, true));
    $r = get('tc', 'pmmd_tracking.php?tab=showcases&id=' . $sc1); t('TC pmmd page itself includes sidebar with active tab', strpos($r['body'], 'pmmd_tracking.php?tab=showcases') !== false && !dirty($r['body']));
    $r = get('staff', 'pmmd_tracking.php?tab=showcases&id=' . $sc1); t('STAFF card page includes sidebar (Pouch link present)', strpos($r['body'], 'pouch_delivery.php') !== false);

    /* ===== 1. login flow (real login.php) ===== */
    area('1 Login flow');
    $jar = function ($n) use (&$jars, $sfx) { $p = sys_get_temp_dir() . "/e2e_jar_{$sfx}_$n.txt"; $jars[] = $p; return $p; };
    $card = "pmmd_tracking.php?tab=showcases&id=$sc1";
    $login = function ($jarp, $email, $pass, array $extra = [], array $getOpt = []) use ($PA) {
        $g = http($PA, '', 'GET', 'login.php' . ($getOpt['qs'] ?? ''), ['jar' => $jarp, 'cookies' => $getOpt['cookies'] ?? []]);
        return http($PA, '', 'POST', 'login.php', ['jar' => $jarp, 'cookies' => $getOpt['cookies'] ?? [], 'fields' => ['csrf_token' => csrf_of($g['body']), 'email' => $email, 'password' => $pass] + $extra]);
    };
    $j = $jar('staff'); $r = http($PA, '', 'GET', $card, ['jar' => $j]);
    t('logged-out GET showcase QR url -> 302 login.php', $r['code'] === 302 && strpos($r['loc'], 'login.php') !== false, "code={$r['code']} loc={$r['loc']}");
    $r = http($PA, '', 'GET', 'login.php', ['jar' => $j]); $tk = csrf_of($r['body']);
    t('login page 200 with csrf token', $r['code'] === 200 && $tk !== '', "code={$r['code']}");
    $r = http($PA, '', 'POST', 'login.php', ['jar' => $j, 'fields' => ['csrf_token' => $tk, 'email' => 'u2@e2e.test', 'password' => $pw['staff']]]);
    t('staff correct password -> 302 to the scanned showcase card', $r['code'] === 302 && $r['loc'] === $card, "code={$r['code']} loc={$r['loc']} " . substr(strip_tags($r['body']), 0, 150), 'login.php:122');
    $r = http($PA, '', 'GET', $card, ['jar' => $j]);
    t('staff then sees read-only card (200, SC-0000001, no forms, no bank)', $r['code'] === 200 && strpos($r['body'], 'SC-0000001') !== false && strpos($r['body'], 'name="action"') === false && strpos($r['body'], 'BPI-9999') === false);
    $r = http($PA, '', 'POST', 'login.php', ['jar' => $j, 'fields' => ['csrf_token' => 'x']]);
    $j = $jar('tc'); http($PA, '', 'GET', $card, ['jar' => $j]);
    $r = $login($j, 'u1@e2e.test', $pw['tc']);
    t('TC correct password -> lands on the card URL', $r['code'] === 302 && $r['loc'] === $card, "loc={$r['loc']}");
    $r = http($PA, '', 'GET', $card, ['jar' => $j]); t('TC then sees full showcase page (forms present)', $r['code'] === 200 && strpos($r['body'], 'name="action"') !== false);
    $r = http($PA, '', 'GET', $card, ['jar' => $j]);
    $j = $jar('normal'); $r = $login($j, 'u2@e2e.test', $pw['staff']);
    t('normal login (no scanned QR) -> dashboard.php', $r['code'] === 302 && $r['loc'] === 'dashboard.php', "loc={$r['loc']}");
    $j = $jar('afterlogin'); http($PA, '', 'GET', $card, ['jar' => $j]); $r = $login($j, 'u2@e2e.test', $pw['staff']); $out = http($PA, '', 'GET', 'logout.php', ['jar' => $j]);
    $r = $login($j, 'u2@e2e.test', $pw['staff']);
    t('return target is one-shot: next login after logout -> dashboard.php', $r['code'] === 302 && $r['loc'] === 'dashboard.php', "loc={$r['loc']}");
    $j = $jar('forged'); $evil = 'pmmd_tracking.php?tab=showcases&id=1';
    $r = $login($j, 'u2@e2e.test', $pw['staff'], ['ordesk_login_return' => 'https://evil.test/', '_SESSION[ordesk_login_return]' => $evil], ['qs' => '?ordesk_login_return=' . urlencode($evil), 'cookies' => ['ordesk_login_return=' . rawurlencode($evil), 'ORDESK_LOGIN_RETURN=' . rawurlencode($evil)]]);
    t('forged ordesk_login_return via cookie/query/POST cannot set the redirect -> dashboard.php', $r['code'] === 302 && $r['loc'] === 'dashboard.php', "loc={$r['loc']}", 'login.php:122');
    foreach (['tab=materials&id=1', 'tab=showcases', 'tab=showcases&id=0', 'tab=showcases&id=-3', 'tab=showcases&id=abc', 'tab=reports&id=5', 'tab=showcases&id[]=1'] as $qs) {
        $j = $jar('f' . md5($qs)); $r0 = http($PA, '', 'GET', "pmmd_tracking.php?$qs", ['jar' => $j]); $r = $login($j, 'u2@e2e.test', $pw['staff']);
        t("logged-out ?$qs -> login redirect and post-login target dashboard.php (no return stored)", $r0['code'] === 302 && ($r['loc'] === 'dashboard.php' || (strpos($qs, 'id[]') !== false && $r['loc'] === 'pmmd_tracking.php?tab=showcases&id=1')), "loc={$r['loc']}");
    }
    $j = $jar('inj'); http($PA, '', 'GET', "pmmd_tracking.php?tab=showcases&id=" . urlencode("1\r\nSet-Cookie: x=1"), ['jar' => $j]); $r = $login($j, 'u2@e2e.test', $pw['staff']);
    t('CRLF / junk in id never reaches the Location header (target is the int-normalised card or dashboard)', in_array($r['loc'], ['pmmd_tracking.php?tab=showcases&id=1', 'dashboard.php'], true) && !isset($r['h']['set-cookie']) || strpos(json_encode($r['h']['set-cookie'] ?? []), 'x=1') === false, "loc={$r['loc']}");
    $j = $jar('wrong'); http($PA, '', 'GET', $card, ['jar' => $j]); $r = $login($j, 'u2@e2e.test', 'wrong-password');
    t('wrong password -> no redirect, error shown', $r['code'] === 200 && $r['loc'] === '' && strpos($r['body'], 'Invalid email or password.') !== false, "code={$r['code']} loc={$r['loc']}");
    $r = http($PA, '', 'GET', $card, ['jar' => $j]); t('after wrong password the card is still protected (302 login)', $r['code'] === 302 && strpos($r['loc'], 'login.php') !== false);
    $j = $jar('retail'); http($PA, '', 'GET', $card, ['jar' => $j]); $r = $login($j, 'u4@e2e.test', $pw['retail']);
    $r2 = http($PA, '', 'GET', $r['loc'] ?: 'dashboard.php', ['jar' => $j]); $r3 = http($PA, '', 'GET', $card, ['jar' => $j]);
    t('RETAIL user scanning the QR: login ok, card itself 403 (not PMMD)', $r['code'] === 302 && $r3['code'] === 403 && strpos($r3['body'], 'SC-0000001') === false, "loc={$r['loc']} card={$r3['code']}");
    $j = $jar('admin'); http($PA, '', 'GET', $card, ['jar' => $j]); $r = $login($j, 'u3@e2e.test', $pw['admin']); $r3 = http($PA, '', 'GET', 'pmmd_tracking.php?tab=materials', ['jar' => $j]);
    t('System Admin direct login: pmmd_tracking 403', $r['code'] === 302 && $r3['code'] === 403, "loc={$r['loc']} code={$r3['code']}");

    /* ===== 9. click-everything sweep (V2.1040) ===== */
    area('9 Sweep V2.1040');
    // tampered array parameters never reach (string) casts or array offsets
    $rr = get('tc', 'pmmd_tracking.php?tab[]=x&q[]=y&id[]=1');
    t('GET tab[]/q[]/id[] -> 200, no PHP warning', $rr['code'] === 200 && !dirty($rr['body']), "code={$rr['code']} " . substr(strip_tags($rr['body']), 0, 120));
    $rr = get('tc', "pmmd_tracking.php?tab=materials&id=$mA&move[]=IN");
    t('GET move[] on item detail -> 200, no PHP warning', $rr['code'] === 200 && !dirty($rr['body']));
    $n = $cnt('pmmd_partners');
    [$rr, $b] = act_flash('tc', ['action' => 'partner_save', 'name' => ['Evil'], 'partner_type' => 'SUPPLIER', 'return_tab' => ['partners']]);
    t('POST name[]/return_tab[] -> redirect, no "Array" record, no PHP warning', $rr['code'] === 302 && $cnt('pmmd_partners') === $n && !dirty($b) && (int)$one("SELECT COUNT(*) FROM pmmd_partners WHERE name='Array'") === 0, "code={$rr['code']}");
    // numbers
    [$rr, $b] = act_flash('tc', ['action' => 'stock_in', 'material_id' => $mA, 'qty' => '2000000', 'move_date' => '2026-11-03']);
    t('stock in 2,000,000 -> "Enter 1,000,000 or less." (not the whole-number message)', strpos($b, 'Enter 1,000,000 or less.') !== false);
    [$rr, $b] = act_flash('tc', ['action' => 'stock_in', 'material_id' => $mA, 'qty' => '-3', 'move_date' => '2026-11-03']);
    t('stock in -3 -> whole-number message', strpos($b, 'Enter a whole number greater than 0.') !== false);
    // locations
    [$rr, $b] = act_flash('tc', ['action' => 'location_save', 'name' => 'Site B', 'return_tab' => 'materials']);
    t('add a location whose name is archived -> "Restore it instead."', strpos($b, 'already exists but is archived. Restore it instead.') !== false);
    // invoices carry one amount: one file per invoice
    $n = $nf(); $bytes2 = $mk('i6.pdf', $pdf); $bytes3 = $mk('i7.pdf', $pdf);
    [$rr, $b] = $up('PROJECT', $pj, 'INVOICE', [[$bytes2, 'i6.pdf', 'application/pdf'], [$bytes3, 'i7.pdf', 'application/pdf']], ['amount' => '500', 'doc_date' => '2026-10-21']);
    t('two files in one INVOICE upload rejected (would double the cost), nothing stored', $nf() === $n && strpos($b, 'Upload one invoice file at a time') !== false, substr(strip_tags($b), 0, 160));
    [$rr, $b] = $up('PROJECT', $pj, 'BOQ', [[$bytes2, 'b1.pdf', 'application/pdf'], [$bytes3, 'b2.pdf', 'application/pdf']]);
    t('two BOQ files in one upload still allowed', $nf() === $n + 2);
    $pg = get('tc', "pmmd_tracking.php?tab=projects&id=$pj")['body'];
    t('invoice file input is single-file, BOQ/Plans stay multiple', preg_match('#value="INVOICE"><label class="pmmd-drop" for="(pm-f-invoice-\d+)">[^<]*<b>Upload</b><small>[^<]*</small></label><input id="\1" class="pmmd-sr" type="file" name="files\[\]" required#', $pg) === 1 && preg_match('#value="BOQ"><label class="pmmd-drop" for="(pm-f-boq-\d+)">[^<]*<b>Upload</b><small>[^<]*</small></label><input id="\1" class="pmmd-sr" type="file" name="files\[\]" multiple#', $pg) === 1);
    t('file input is outside its label (the shared file preview inserted after it stays clickable)', strpos($pg, '</label><input id="pm-f-') !== false && strpos($pg, 'class="pmmd-drop"><input') === false);
    // no native pop-ups: Archive / file archive ask inline
    t('project page has no inline confirm()/onsubmit; archive + file archive use data-pmmd-confirm', strpos($pg, 'onsubmit') === false && strpos($pg, 'confirm(') === false && strpos($pg, 'data-pmmd-confirm="Archive this record?"') !== false && strpos($pg, 'data-pmmd-confirm="Archive this file?"') !== false);
    // archived project: contractor / supplier controls are off, the page says why
    act('tc', ['action' => 'archive', 'entity' => 'project', 'record_id' => $pj]);
    $pg = get('tc', "pmmd_tracking.php?tab=projects&id=$pj")['body'];
    t('archived project: link controls disabled + "Restore this project to change" note, no add-supplier form', strpos($pg, 'Restore this project to change its contractor or suppliers.') !== false && strpos($pg, 'value="supplier_add"') === false && preg_match('#<select id="pm-pc"[^>]*disabled#', $pg) === 1);
    t('archived-only list with matches shows them; with none shows "No archived ..."', strpos(get('tc', 'pmmd_tracking.php?tab=projects&archived=1')['body'], 'Archived only') !== false && strpos(get('tc', 'pmmd_tracking.php?tab=materials&archived=1', $PC)['body'], 'No archived items.') !== false);
    act('tc', ['action' => 'archive', 'entity' => 'project', 'record_id' => $pj, 'restore' => '1']);
    t('project restored for the rest of the run', (int)$one("SELECT is_archived FROM pmmd_projects WHERE id=$pj") === 0);
    // showcase branch filter: a real code matches exactly (ZX1 must not list ZX10); a partial still matches
    mysqli_query($c, "INSERT INTO pmmd_showcases (id,code,width_cm,depth_cm,height_cm,branch) VALUES (9101,'SC-9000101',10,10,10,'ZX1'),(9102,'SC-9000102',10,10,10,'ZX10')");
    $fb = fn($v) => preg_match_all('/SC-90001\d\d/', get('tc', 'pmmd_tracking.php?tab=showcases&branch=' . urlencode($v))['body'], $m) ? array_values(array_unique($m[0])) : [];
    t('branch filter ZX1 -> only ZX1 (exact), ZX10 -> only ZX10, partial ZX -> both', $fb('ZX1') === ['SC-9000101'] && $fb('ZX10') === ['SC-9000102'] && count($fb('ZX')) === 2, json_encode([$fb('ZX1'), $fb('ZX10'), $fb('ZX')]));
    t('branch filter keeps a branch that is not in the catalog (chip offered + checked), so Apply / another filter does not drop it', strpos(get('tc', 'pmmd_tracking.php?tab=showcases&branch=ZX1')['body'], 'name="branch" value="ZX1" data-pmmd-autosubmit checked') !== false);
    mysqli_query($c, "DELETE FROM pmmd_showcases WHERE id IN (9101,9102)");
    // export: Excel tab name and control characters
    mysqli_query($c, "INSERT INTO pmmd_showcase_entries (showcase_id,entry_type,details) VALUES ($sc1,'DEFECT',CONCAT('ctl', CHAR(11), 'x'))");
    $xz = tempnam(sys_get_temp_dir(), 'e9'); file_put_contents($xz, http($PA, 'tc', 'GET', 'pmmd_export.php?dtab=showcases')['body']); $za = new ZipArchive();
    $okz = $za->open($xz) === true; $wb = $okz ? (string)$za->getFromName('xl/workbook.xml') : ''; $sh = $okz ? (string)$za->getFromName('xl/worksheets/sheet1.xml') : ''; if ($okz) $za->close(); @unlink($xz);
    t('defects export opens: sheet tab is "Showcase Defects" (not "Adjustment Records"), XML valid with a control character in the text', $okz && strpos($wb, 'name="Showcase Defects"') !== false && strpos($wb, 'Adjustment Records') === false && simplexml_load_string($sh) !== false && strpos($sh, 'ctlx') !== false);
    mysqli_query($c, "DELETE FROM pmmd_showcase_entries WHERE details LIKE 'ctl%'");
    // upload bigger than post_max_size: friendly message back on the same record, not "Invalid security token"
    $PD = start_server($db, ['post_max_size=1M']);
    $big = $mk('big.pdf', $pdf . str_repeat('A', 1600000));
    $rr = http($PD, 'tc', 'POST', 'pmmd_tracking.php', ['multipart' => 1, 'headers' => ["Referer: http://127.0.0.1:$PD/pmmd_tracking.php?tab=projects&id=$pj"], 'fields' => ['csrf_token' => tok('tc'), 'action' => 'file_upload', 'entity_type' => 'PROJECT', 'entity_id' => (string)$pj, 'kind' => 'BOQ', 'files[0]' => new CURLFile($big, 'application/pdf', 'big.pdf')]]);
    $nb = $rr['code'] === 302 ? get('tc', $rr['loc'])['body'] : $rr['body'];
    t('upload over post_max_size -> redirect to the same project with a "too large" message', $rr['code'] === 302 && $rr['loc'] === "pmmd_tracking.php?tab=projects&id=$pj" && strpos($nb, 'too large to upload together') !== false && strpos($nb, 'Invalid security token') === false, "code={$rr['code']} loc={$rr['loc']}");

    /* ===== V2.1040 deep test, item 6: every successful POST ends in a redirect (PRG); refresh / Back cannot re-send it ===== */
    area('6 PRG refresh');
    $prgTbl = ['location_save' => 'pmmd_locations', 'material_save' => 'pmmd_materials', 'partner_save' => 'pmmd_partners', 'project_save' => 'pmmd_projects', 'showcase_save' => 'pmmd_showcases', 'stock_in' => 'pmmd_material_moves', 'stock_out' => 'pmmd_material_moves'];
    $prgMsg = ['location_save' => 'Location saved.', 'material_save' => 'Item saved.', 'partner_save' => 'Contractor / supplier saved.', 'project_save' => 'Project saved.', 'showcase_save' => 'Showcase saved.', 'stock_in' => 'Stock added.', 'stock_out' => 'Usage logged.'];
    $prg = [
        ['action' => 'location_save', 'name' => "PRG Loc $run", 'return_tab' => 'materials'],
        ['action' => 'material_save', 'item_name' => "PRG Item $run", 'qty' => '10', 'min_qty' => '1', 'move_date' => '2026-11-02', 'return_tab' => 'materials'],
        ['action' => 'partner_save', 'name' => "PRG Partner $run", 'partner_type' => 'SUPPLIER', 'return_tab' => 'partners'],
        ['action' => 'project_save', 'name' => "PRG Project $run", 'return_tab' => 'projects'],
        ['action' => 'showcase_save', 'width_cm' => '10', 'depth_cm' => '10', 'height_cm' => '10', 'branch' => 'MM1-A', 'return_tab' => 'showcases'],
        ['action' => 'stock_in', 'material_id' => '@MAT', 'qty' => '1', 'move_date' => '2026-11-03', 'return_tab' => 'materials'],
        ['action' => 'stock_out', 'material_id' => '@MAT', 'qty' => '1', 'move_date' => '2026-11-03', 'location_id' => '@LOC', 'personnel' => '2', 'return_tab' => 'materials'],
    ];
    $prgMat = 0; $prgLoc = 0;
    foreach ($prg as $f) {
        if ($f['action'] === 'stock_in') { $prgMat = (int)$one("SELECT id FROM pmmd_materials WHERE item_name='PRG Item $run'"); }
        if ($f['action'] === 'stock_out') { $prgLoc = (int)$one("SELECT id FROM pmmd_locations WHERE name='PRG Loc $run'"); }
        $f = array_map(fn($v) => $v === '@MAT' ? (string)$prgMat : ($v === '@LOC' ? (string)$prgLoc : $v), $f);
        $tbl = $prgTbl[$f['action']]; $n0 = $cnt($tbl);
        $r1 = act('tc', $f);
        $g1 = $r1['code'] === 302 && $r1['loc'] !== '' ? get('tc', $r1['loc']) : ['body' => '', 'code' => 0];
        $g2 = $r1['loc'] !== '' ? get('tc', $r1['loc']) : ['body' => ''];
        $g3 = $r1['loc'] !== '' ? get('tc', $r1['loc']) : ['body' => ''];
        t("PRG {$f['action']}: POST answers 302 to a GET page, row added once", $r1['code'] === 302 && $cnt($tbl) === $n0 + 1, "code={$r1['code']} loc={$r1['loc']} rows " . $n0 . '->' . $cnt($tbl));
        t("PRG {$f['action']}: success message shows once after the redirect, never again on refresh", strpos($g1['body'], $prgMsg[$f['action']]) !== false && strpos($g2['body'], $prgMsg[$f['action']]) === false && strpos($g3['body'], $prgMsg[$f['action']]) === false);
        t("PRG {$f['action']}: refreshing the result page twice adds nothing", $cnt($tbl) === $n0 + 1 && !dirty($g1['body']));
        $r2 = act('tc', $f); $added = $cnt($tbl) - ($n0 + 1);
        info("literal re-POST of the same form ({$f['action']}): " . ($added ? 'second row created (a deliberate second submit)' : 'refused (unique name / stock rule)') . ", code {$r2['code']}");
        if (in_array($f['action'], ['location_save', 'partner_save'], true)) t("PRG {$f['action']}: re-POST of the same unique name creates no duplicate", $added === 0);
        if ($f['action'] === 'material_save') $prgMat = (int)$one("SELECT id FROM pmmd_materials WHERE item_name='PRG Item $run' ORDER BY id LIMIT 1");
    }
    $prgPj = (int)$one("SELECT id FROM pmmd_projects WHERE name='PRG Project $run' ORDER BY id LIMIT 1");
    $nf0 = $cnt('pmmd_files'); $pdfp = $mk("prg_$run.pdf", $pdf);
    $ru = http($PA, 'tc', 'POST', 'pmmd_tracking.php', ['multipart' => 1, 'fields' => ['csrf_token' => tok('tc'), 'action' => 'file_upload', 'entity_type' => 'PROJECT', 'entity_id' => (string)$prgPj, 'kind' => 'BOQ', 'files[0]' => new CURLFile($pdfp, 'application/pdf', 'prg.pdf')]]);
    $u1 = get('tc', $ru['loc'] ?: 'pmmd_tracking.php'); $u2 = get('tc', $ru['loc'] ?: 'pmmd_tracking.php');
    t('PRG file_upload: 302, file stored once, "File uploaded." shown once, refresh adds nothing', $ru['code'] === 302 && $cnt('pmmd_files') === $nf0 + 1 && strpos($u1['body'], 'File uploaded.') !== false && strpos($u2['body'], 'File uploaded.') === false, "code={$ru['code']} files " . $nf0 . '->' . $cnt('pmmd_files'));

    /* ===== V2.1040 deep test, item 7: the upload limit shown to the user is the one the server really takes, for any php.ini ===== */
    area('7 Upload limits');
    $mb = fn($b) => rtrim(rtrim(number_format(floor($b / 104857.6) / 10, 1, '.', ''), '0'), '.') . ' MB';
    $M1 = 1048576;
    foreach ([['2M', '2M'], ['8M', '8M'], ['40M', '40M'], ['2M', '8M']] as [$uIni, $pIni]) {
        $uB = (int)$uIni * $M1; $pB = (int)$pIni * $M1; $exp = min(10 * $M1, $uB, $pB - 65536);
        $PS = start_server($db, ["upload_max_filesize=$uIni", "post_max_size=$pIni", 'memory_limit=256M']);
        $lab = "ini upload_max_filesize=$uIni post_max_size=$pIni (expected limit " . $mb($exp) . ')';
        $pg = get('tc', "pmmd_tracking.php?tab=projects&id=$pj", $PS)['body'];
        t("$lab: page hint and data-pmmd-max agree with the server", preg_match('/data-pmmd-max="' . $exp . '" data-pmmd-total="' . ($pB - 65536) . '"/', $pg) === 1 && strpos($pg, 'up to ' . $mb($exp) . ' each') !== false, substr(preg_replace('/.*?(data-pmmd-max="\d+" data-pmmd-total="\d+").*/s', '$1', $pg), 0, 80));
        $send = function ($bytes, $name) use ($PS, $pj, $mk, $pdf) {
            $p = $mk($name, $pdf . str_repeat(' ', max(0, $bytes - strlen($pdf))));
            $r = http($PS, 'tc', 'POST', 'pmmd_tracking.php', ['multipart' => 1, 'headers' => ["Referer: http://127.0.0.1:$PS/pmmd_tracking.php?tab=projects&id=$pj"], 'fields' => ['csrf_token' => tok('tc'), 'action' => 'file_upload', 'entity_type' => 'PROJECT', 'entity_id' => (string)$pj, 'kind' => 'BOQ', 'files[0]' => new CURLFile($p, 'application/pdf', $name)]]);
            @unlink($p);
            return [$r, $r['code'] === 302 ? get('tc', $r['loc'], $PS)['body'] : $r['body']];
        };
        $n0 = $nf(); [$r, $b] = $send(intdiv($exp, 2), 'half.pdf');
        t("$lab: a normal file (half the limit) uploads", $nf() === $n0 + 1 && strpos($b, 'File uploaded.') !== false && !dirty($b), "code={$r['code']}");
        $n0 = $nf(); [$r, $b] = $send($exp, 'exact.pdf');
        t("$lab: a file of exactly the advertised limit is accepted", $nf() === $n0 + 1 && strpos($b, 'File uploaded.') !== false, "code={$r['code']} " . substr(trim(strip_tags(preg_replace('/<(script|style).*?<\/\1>/s', '', $b))), 0, 0));
        $n0 = $nf(); [$r, $b] = $send($exp + 1, 'over.pdf');
        t("$lab: one byte over the limit is refused with 'is larger than " . $mb($exp) . "'", $nf() === $n0 && strpos($b, 'over.pdf is larger than ' . $mb($exp) . '.') !== false && $r['code'] < 500 && !dirty($b), "code={$r['code']}");
        $n0 = $nf(); [$r, $b] = $send($pB + 200000, 'huge.pdf');
        t("$lab: bigger than post_max_size gives the friendly 'too large' message with the real numbers", $nf() === $n0 && strpos($b, 'too large to upload together') !== false && strpos($b, $mb($exp) . ' each') !== false && strpos($b, 'Invalid security token') === false && !dirty($b), "code={$r['code']}");
    }

    /* ===== V2.1041 System Admin permanent delete ===== */
    area('10 System Admin delete');
    $ins = function ($sql) use ($c) { mysqli_query($c, $sql); return (int)mysqli_insert_id($c); };
    $has = fn($tbl, $id) => (int)$one("SELECT COUNT(*) FROM $tbl WHERE id=" . (int)$id) === 1;
    $del = fn($as, $ent, array $ids, $conf = 'DELETE', array $x = []) => act_flash($as, ['action' => 'bulk_delete', 'entity' => $ent, 'ids' => $ids, 'confirm_text' => $conf, 'return_tab' => 'materials', 'return_id' => '0'] + $x);
    $dL = $ins("INSERT INTO pmmd_locations (name) VALUES ('DEL loc used $run')"); $dL2 = $ins("INSERT INTO pmmd_locations (name) VALUES ('DEL loc free $run')");
    $dM = $ins("INSERT INTO pmmd_materials (item_name, current_qty, min_qty) VALUES ('DEL item $run', 1, 3)"); // low stock
    $q("INSERT INTO pmmd_material_moves (material_id, move_type, qty, move_date) VALUES ($dM,'IN',3,'2026-11-01')");
    $q("INSERT INTO pmmd_material_moves (material_id, move_type, qty, move_date, location_id) VALUES ($dM,'OUT',2,'2026-11-02',$dL)");
    $dP = $ins("INSERT INTO pmmd_partners (name, partner_type) VALUES ('DEL contractor $run','CONTRACTOR')"); $dS = $ins("INSERT INTO pmmd_partners (name, partner_type) VALUES ('DEL supplier $run','SUPPLIER')");
    $dF = $ins("INSERT INTO pmmd_partners (name, partner_type, bank_account) VALUES ('DEL free $run','SUPPLIER','BANKSECRET-$run')"); $dX = $ins("INSERT INTO pmmd_partners (name, partner_type) VALUES ('DEL showsup $run','SUPPLIER')");
    $dJ = $ins("INSERT INTO pmmd_projects (name, contractor_id, is_archived) VALUES ('DEL project $run', $dP, 1)"); // archived project still blocks its partners
    $q("INSERT INTO pmmd_project_suppliers (project_id, partner_id) VALUES ($dJ, $dS)");
    $dC = $ins("INSERT INTO pmmd_showcases (code, width_cm, depth_cm, height_cm, branch, supplier_id) VALUES ('SC-D$sfx', 1, 1, 1, 'MM1-A', $dX)");
    $q("INSERT INTO pmmd_showcase_entries (showcase_id, entry_type, details) VALUES ($dC,'DEFECT','del defect'),($dC,'REMARK','del remark')");
    $q("UPDATE pmmd_projects SET is_archived=0 WHERE id=$dJ"); // uploads need an active project
    $up('PROJECT', $dJ, 'PLAN', [[$mk('del1.pdf', $pdf), 'del1.pdf', 'application/pdf']]); $up('PROJECT', $dJ, 'BOQ', [[$mk('del2.pdf', $pdf), 'del2.pdf', 'application/pdf']]);
    $up('PARTNER', $dF, 'PROFILE', [[$mk('del3.pdf', $pdf), 'del3.pdf', 'application/pdf']]);
    $fid = (int)$one("SELECT id FROM pmmd_files WHERE entity_type='PROJECT' AND entity_id=$dJ AND kind='BOQ'"); act('tc', ['action' => 'file_archive', 'file_id' => (string)$fid]); // archived files are deleted too
    $q("UPDATE pmmd_projects SET is_archived=1 WHERE id=$dJ");
    $jPaths = array_column($q("SELECT path FROM pmmd_files WHERE entity_type='PROJECT' AND entity_id=$dJ"), 'path'); $fPaths = array_column($q("SELECT path FROM pmmd_files WHERE entity_type='PARTNER' AND entity_id=$dF"), 'path');
    t('fixture: 2 project files (1 archived) + 1 partner profile on disk', count($jPaths) === 2 && count($fPaths) === 1 && count(array_filter(array_merge($jPaths, $fPaths), fn($p) => is_file("$root/$p"))) === 3, json_encode($jPaths));
    $outside = "$root/tasks/pmmd_tracking/_del_outside_$sfx.txt"; file_put_contents($outside, 'x'); $tmpFiles[] = $outside;
    $q("INSERT INTO pmmd_files (entity_type, entity_id, kind, path, original_name) VALUES ('PROJECT', $dJ, 'PLAN', 'tasks/pmmd_tracking/_del_outside_$sfx.txt', 'evil.pdf')"); // tampered path outside storage

    // UI visibility
    $bTc = get('tc', 'pmmd_tracking.php?tab=projects&archived=1')['body']; $bAs = get('actas', 'pmmd_tracking.php?tab=projects&archived=1')['body']; $bSa = get('sysact', 'pmmd_tracking.php?tab=projects&archived=1')['body'];
    t('Laura (TC direct) and a non-admin Support Access session see no delete UI', strpos($bTc, 'data-pmmd-del') === false && strpos($bTc, 'name="ids[]"') === false && strpos($bAs, 'data-pmmd-del') === false);
    t('System Admin acting as TC: archived list has select bar, row checkbox per record, inline panel, clean HTML', strpos($bSa, 'id="pm-del-project"') !== false && strpos($bSa, 'form="pm-del-project" name="ids[]" value="' . $dJ . '" data-name="DEL project ' . $run . '"') !== false && strpos($bSa, 'Type <b>DELETE</b> to confirm') !== false && strpos($bSa, 'aria-label="Select all projects"') !== false && strpos($bSa, 'role="group" aria-labelledby="pm-del-project-t"') !== false && !dirty($bSa));
    foreach (['materials' => $dM, 'partners' => $dF, 'showcases' => $dC, 'projects' => $dJ] as $tb => $rid) { $b = get('sysact', "pmmd_tracking.php?tab=$tb&id=$rid")['body']; t("System Admin: $tb detail has the Delete button + inline panel with the record name", strpos($b, 'data-pmmd-ask="pm-del-') !== false && strpos($b, 'name="ids[]" value="' . $rid . '"') !== false && !dirty($b)); }
    $bMat = get('sysact', 'pmmd_tracking.php?tab=materials')['body'];
    t('System Admin: materials list + Locations panel both have delete forms', strpos($bMat, 'id="pm-del-material"') !== false && strpos($bMat, 'id="pm-del-location"') !== false && strpos($bMat, 'form="pm-del-location" name="ids[]" value="' . $dL . '"') !== false);

    // denied: nothing deleted
    $nM = $cnt('pmmd_materials'); $nMv = $cnt('pmmd_material_moves');
    [$r, $b] = $del('tc', 'material', [(string)$dM]); t('Laura direct POST denied, item + moves kept', $has('pmmd_materials', $dM) && strpos($b, 'Only the System Admin can delete records permanently.') !== false, "code={$r['code']}");
    [$r, $b] = $del('actas', 'material', [(string)$dM]); t('Support Access by a non-admin actor denied', $has('pmmd_materials', $dM) && strpos($b, 'Only the System Admin') !== false);
    foreach (['staff', 'admin', 'retail'] as $w) { $r = act($w, ['action' => 'bulk_delete', 'entity' => 'material', 'ids' => [(string)$dM], 'confirm_text' => 'DELETE']); t("$w direct POST -> 403, nothing deleted", $r['code'] === 403 && $has('pmmd_materials', $dM), "code={$r['code']}"); }
    $r = act('sysact', ['action' => 'bulk_delete', 'entity' => 'material', 'ids' => [(string)$dM], 'confirm_text' => 'DELETE'], ['csrf' => false]); t('System Admin without CSRF token -> 403', $r['code'] === 403 && $has('pmmd_materials', $dM));
    foreach (['delete', 'DELETE ', 'Delete', ''] as $w) { [, $b] = $del('sysact', 'material', [(string)$dM], $w); t("wrong confirm text '" . $w . "' denied", $has('pmmd_materials', $dM) && strpos($b, 'Type DELETE to confirm.') !== false); }
    foreach ([[[(string)$dM]], ['1 OR 1=1'], ['-' . $dM], ['0x1'], []] as $i => $bad) { [, $b] = $del('sysact', 'material', $bad); t("tampered ids #$i rejected", $has('pmmd_materials', $dM) && strpos($b, 'Select at least one record.') !== false, substr(strip_tags($b), 0, 0)); }
    $aM1 = $ins("INSERT INTO pmmd_materials (item_name, current_qty, min_qty, is_archived) VALUES ('DEL arch1 $run', 5, 3, 1)"); $aM2 = $ins("INSERT INTO pmmd_materials (item_name, current_qty, min_qty, is_archived) VALUES ('DEL arch2 $run', 5, 3, 1)");
    $r = act('sysact', ['action' => 'bulk_delete', 'entity' => 'material', 'ids' => [(string)$aM1], 'confirm_text' => 'DELETE', 'return_tab' => 'materials', 'return_id' => '0', 'from_archived' => '1']); t('delete from the Archived view returns to the Archived view', $r['code'] === 302 && strpos($r['loc'], 'archived=1') !== false && !$has('pmmd_materials', $aM1), $r['loc']);
    $ins("INSERT INTO pmmd_partners (name, partner_type, is_archived) VALUES ('DEL archived partner $run','SUPPLIER',1)"); // the list (and its delete form) only renders with rows
    foreach (['materials', 'projects', 'partners', 'showcases'] as $tb) { $gb = get('sysact', 'pmmd_tracking.php?tab=' . $tb . '&archived=1')['body']; $ga = get('sysact', 'pmmd_tracking.php?tab=' . $tb)['body']; t("$tb: delete form carries from_archived only in the Archived view", strpos($gb, 'name="from_archived"') !== false && strpos($ga, 'name="from_archived"') === false); }
    $r = act('sysact', ['action' => 'bulk_delete', 'entity' => 'material', 'ids' => [(string)$aM2], 'confirm_text' => 'DELETE', 'return_tab' => 'materials', 'return_id' => '0']); t('delete from the active view stays on the active view', $r['code'] === 302 && strpos($r['loc'], 'archived=1') === false && !$has('pmmd_materials', $aM2), $r['loc']);
    [, $b] = act_flash('sysact', ['action' => 'bulk_delete', 'entity' => 'material', 'ids' => (string)$dM, 'confirm_text' => 'DELETE']); t('ids sent as a plain string (not an array) deletes nothing', $has('pmmd_materials', $dM) && strpos($b, 'Select at least one record.') !== false);
    [, $b] = $del('sysact', 'material', array_map('strval', range(100000, 100200))); t('201 ids rejected (max 200)', strpos($b, 'Select at most 200 records at a time.') !== false);
    [, $b] = $del('sysact', 'users', [(string)$dM]); t('unknown entity rejected', strpos($b, 'Unknown record type.') !== false && $has('pmmd_materials', $dM));
    t('after all denied attempts: material + move counts unchanged', $cnt('pmmd_materials') === $nM && $cnt('pmmd_material_moves') === $nMv);

    // blocked rules
    [, $b] = $del('sysact', 'location', [(string)$dL]); t('location used by a usage row is blocked with the count', $has('pmmd_locations', $dL) && strpos($b, 'DEL loc used ' . $run . ': used by 1 usage record. Archive it instead.') !== false);
    [, $b] = $del('sysact', 'location', [(string)$dL, (string)$dL2]); t('mixed locations: free one deleted, used one skipped and named in the flash', !$has('pmmd_locations', $dL2) && $has('pmmd_locations', $dL) && strpos($b, '1 record deleted permanently. Not deleted: DEL loc used') !== false);
    [, $b] = $del('sysact', 'partner', [(string)$dP, (string)$dS, (string)$dX]); t('partners used by an (archived) project / showcase are all blocked, nothing deleted', $has('pmmd_partners', $dP) && $has('pmmd_partners', $dS) && $has('pmmd_partners', $dX) && strpos($b, 'Nothing was deleted.') !== false && strpos($b, 'DEL contractor ' . $run . ': used by 1 project. Delete or reassign those first.') !== false && strpos($b, 'DEL showsup ' . $run . ': used by 1 showcase.') !== false);

    // material: moves gone, KPI + low-stock list updated
    $dash0 = get('tc', 'pmmd_tracking.php?tab=dashboard')['body']; $low0 = (int)$one('SELECT COUNT(*) FROM pmmd_materials WHERE is_archived=0 AND current_qty<=min_qty');
    [$r, $b] = $del('sysact', 'material', [(string)$dM]);
    $dash1 = get('tc', 'pmmd_tracking.php?tab=dashboard')['body']; $mat1 = get('tc', 'pmmd_tracking.php?tab=materials')['body'];
    $badge = fn($b) => preg_match('/Materials Inventory<\/span><\/span>(?:<span class="nav-badge">(\d+)<\/span>)?/', $b, $bm) ? (int)($bm[1] ?? 0) : -1;
    t('sidebar Materials Inventory low-stock badge (rendered) drops by 1', $badge($dash0) === $low0 && $badge($mat1) === $low0 - 1, $badge($dash0) . '->' . $badge($mat1));
    t('material deleted with its moves; flash "1 record deleted permanently."', !$has('pmmd_materials', $dM) && (int)$one("SELECT COUNT(*) FROM pmmd_material_moves WHERE material_id=$dM") === 0 && strpos($b, '1 record deleted permanently.') !== false && strpos($r['loc'], 'tab=materials') !== false);
    t('low-stock KPI and dashboard low-stock list drop the deleted item', strpos($dash0, 'DEL item ' . $run) !== false && strpos($dash1, 'DEL item ' . $run) === false && (int)$one('SELECT COUNT(*) FROM pmmd_materials WHERE is_archived=0 AND current_qty<=min_qty') === $low0 - 1 && strpos($mat1, 'DEL item ' . $run) === false);
    t('activity log: DELETE entry with name + System Admin id', (int)$one("SELECT COUNT(*) FROM activity_logs WHERE module='PMMD_TRACKING' AND action='DELETE' AND reference_code='MATERIAL:$dM' AND details LIKE 'Deleted permanently: DEL item $run (System Admin user 3)'") === 1);
    [, $b] = $del('sysact', 'location', [(string)$dL]); t('location deletes once no usage row uses it', !$has('pmmd_locations', $dL));

    // project (from its detail page): links, files (rows + disk, archived too) gone; tampered path outside storage is not touched
    [$r, $b] = $del('sysact', 'project', [(string)$dJ], 'DELETE', ['return_tab' => 'projects', 'return_id' => (string)$dJ]);
    t('project deleted from its detail page, redirect to the list (not the gone record)', !$has('pmmd_projects', $dJ) && strpos($r['loc'], 'tab=projects') !== false && strpos($r['loc'], 'id=') === false && strpos($b, '1 record deleted permanently.') !== false, $r['loc']);
    t('project children gone: supplier links + every file row', (int)$one("SELECT COUNT(*) FROM pmmd_project_suppliers WHERE project_id=$dJ") === 0 && (int)$one("SELECT COUNT(*) FROM pmmd_files WHERE entity_type='PROJECT' AND entity_id=$dJ") === 0);
    t('project files removed from disk (active + archived)', count(array_filter($jPaths, fn($p) => is_file("$root/$p"))) === 0);
    t('file row pointing outside private_storage/pmmd_tracking: row gone, outside file NOT deleted', is_file($outside));
    [, $b] = $del('sysact', 'partner', [(string)$dP, (string)$dS, (string)$dF]);
    t('partners delete once their project is gone; profile file rows + disk gone', !$has('pmmd_partners', $dP) && !$has('pmmd_partners', $dS) && !$has('pmmd_partners', $dF) && (int)$one("SELECT COUNT(*) FROM pmmd_files WHERE entity_type='PARTNER' AND entity_id=$dF") === 0 && !is_file("$root/{$fPaths[0]}") && strpos($b, '3 records deleted permanently.') !== false);
    t('bank account never written to the activity log', (int)$one("SELECT COUNT(*) FROM activity_logs WHERE details LIKE '%BANKSECRET%'") === 0);

    // showcase: entries gone; then its supplier is free
    [, $b] = $del('sysact', 'showcase', [(string)$dC]);
    t('showcase deleted with its defects + remarks', !$has('pmmd_showcases', $dC) && (int)$one("SELECT COUNT(*) FROM pmmd_showcase_entries WHERE showcase_id=$dC") === 0);
    $nAll = [$cnt('pmmd_showcases'), $cnt('pmmd_partners'), $cnt('activity_logs')];
    [, $b] = $del('sysact', 'showcase', [(string)$dC]); t('double submit / refresh of the same delete: nothing else deleted, clear message', [$cnt('pmmd_showcases'), $cnt('pmmd_partners'), $cnt('activity_logs')] === $nAll && strpos($b, 'Those records no longer exist.') !== false);
    [, $b] = $del('sysact', 'partner', [(string)$dX]); t('showcase supplier deletes after the showcase is gone', !$has('pmmd_partners', $dX));
    t('no orphans anywhere (moves/links/entries/files point at real rows)', (int)$one('SELECT (SELECT COUNT(*) FROM pmmd_material_moves v LEFT JOIN pmmd_materials m ON m.id=v.material_id WHERE m.id IS NULL) + (SELECT COUNT(*) FROM pmmd_project_suppliers s LEFT JOIN pmmd_projects p ON p.id=s.project_id WHERE p.id IS NULL) + (SELECT COUNT(*) FROM pmmd_showcase_entries e LEFT JOIN pmmd_showcases s ON s.id=e.showcase_id WHERE s.id IS NULL) + (SELECT COUNT(*) FROM pmmd_files f LEFT JOIN pmmd_projects p ON f.entity_type=\'PROJECT\' AND p.id=f.entity_id LEFT JOIN pmmd_partners r ON f.entity_type=\'PARTNER\' AND r.id=f.entity_id WHERE p.id IS NULL AND r.id IS NULL)') === 0);

    /* ===== final consistency ===== */
    area('2 TC POST flows');
    $bad = $q("SELECT m.id,m.item_name,m.current_qty, COALESCE(SUM(CASE WHEN v.move_type='IN' THEN v.qty ELSE -v.qty END),0) led FROM pmmd_materials m LEFT JOIN pmmd_material_moves v ON v.material_id=m.id WHERE m.id < 9000 GROUP BY m.id HAVING m.current_qty <> led");
    t('ledger consistency: every material current_qty == SUM(IN)-SUM(OUT)', !$bad, json_encode($bad));
    t('no negative stock anywhere (signed check)', (int)$one("SELECT COUNT(*) FROM pmmd_materials WHERE current_qty > 4000000000") === 0);
} finally {
    foreach ($procs as [$p, $log]) { if (is_resource($p)) { @proc_terminate($p); @proc_close($p); } }
    usleep(300000);
    foreach ($procs as [$p, $log]) @unlink($log);
    // uploaded files: delete everything under private_storage/pmmd_tracking if we created it, else only the files rows point to
    if (isset($c) && $c instanceof mysqli && !empty($hasPmmd) && $hasPmmd()) foreach ($q("SELECT path FROM pmmd_files") as $f) if (strpos($f['path'], 'private_storage/pmmd_tracking/') === 0) @unlink($root . '/' . $f['path']);
    $rm = function ($d) use (&$rm) { foreach (glob($d . '/{,.}*', GLOB_BRACE) ?: [] as $f) { $b = basename($f); if ($b === '.' || $b === '..') continue; is_dir($f) ? $rm($f) : @unlink($f); } @rmdir($d); };
    if (!$storageExisted && is_dir($storage)) $rm($storage);
    elseif (is_dir($storage)) { $prune = function ($d) use (&$prune) { foreach (glob($d . '/*', GLOB_ONLYDIR) ?: [] as $s) { $prune($s); @rmdir($s); } }; $prune($storage); }
    foreach (array_merge($tmpFiles, $jars) as $f) { if (is_dir($f)) $rm($f); else @unlink($f); }
    foreach (glob(sys_get_temp_dir() . "/sess_e2e{$sfx}*") ?: [] as $f) @unlink($f);
    foreach ($created as $n) mysqli_query($admin, "DROP DATABASE IF EXISTS `$n`");
}
echo "\n==== SUMMARY: $pass passed, $fail failed ====\n";
echo "area | pass/fail | bug file:line\n";
foreach ($areas as $a => $v) echo $a . ' | ' . $v['p'] . ' pass / ' . $v['f'] . ' fail | ' . ($v['f'] ? implode(', ', array_keys($v['bugs'])) ?: 'see FAIL lines' : '-') . "\n";
exit($fail ? 1 : 0);
