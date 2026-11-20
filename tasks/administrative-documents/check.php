<?php
// OUTLINE for dume (Administrative Documents MVP). CLI only, no browser.
// Pattern for DB bootstrap + fixture DB: copy the connection setup used by tasks/summary-schedule/check.php.
// Must drop its own fixture DB in finally{}. Exit 1 on any failure.
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__, 2);
$fail = 0;
$ok = function (bool $cond, string $msg) use (&$fail) { echo ($cond ? 'PASS ' : 'FAIL ') . $msg . PHP_EOL; if (!$cond) $fail++; };

// Scenario 1: rename, keys and URLs intact (static).
// - In each file of PLAN T1, no "Permit Files" outside comments (strip //, /* */, <!-- --> before matching).
// - sidebar.php: exactly one lease_of_contract.php link, "Administrative Documents" summary, Retail + Properties group labels,
//   open condition covers permit_files.php and lease_of_contract.php.
// - PERMIT_FILES key still present in helpers/access.php, notifications.php, assets/ordesk-live-notifications.js.
$strip = function (string $s): string { // shortcut: regex strip, may clip a "//" inside a string literal; fine for these files
    return preg_replace('~/\*.*?\*/|<!--.*?-->|(?<=\s)//[^\n]*|^//[^\n]*~ms', '', $s);
};
$src = function (string $f) use ($root) { return file_get_contents("$root/$f"); };
foreach (['sidebar.php', 'permit_files.php', 'lease_of_contract.php', 'helpers/access.php', 'notifications.php', 'assets/ordesk-live-notifications.js', 'assets/branch_records.js'] as $f) {
    $ok(stripos($strip($src($f)), 'Permit Files') === false, "S1 no visible 'Permit Files' in $f");
}
$sb = $strip($src('sidebar.php'));
$ok(preg_match_all('/lease_of_contract\.php["\']?\s*(?:class|>)/', $sb) === 1 && substr_count($sb, 'href="lease_of_contract.php"') === 1, 'S1 sidebar exactly one lease_of_contract.php href');
$ok(strpos($sb, 'Administrative Documents</span>') !== false, 'S1 sidebar "Administrative Documents" summary');
$ok(strpos($sb, 'side-submenu-group">Retail</div>') !== false && strpos($sb, 'side-submenu-group side-submenu-group-bsr">Properties</div>') !== false, 'S1 sidebar Retail + Properties group labels');
$ok(preg_match('/<details class="side-dropdown" <\?php echo \(sb_is_page\("permit_files\.php"\) \|\| sb_is_page\("lease_of_contract\.php"\)\)/', $sb) === 1, 'S1 sidebar open condition covers permit_files.php + lease_of_contract.php');
foreach (['helpers/access.php', 'notifications.php', 'assets/ordesk-live-notifications.js'] as $f) {
    $ok(strpos($src($f), 'PERMIT_FILES') !== false, "S1 PERMIT_FILES key kept in $f");
}

// Scenario 2: permit reference list (pure PHP, no DB).
// - require helpers/branch_records.php; br_permit_reference_list() = 2 groups, 3 + 5 rows, exact names/agencies from SPEC MVP 3.
// - permit_files.php overview markup renders 2 <table> with <caption>, 8 <tbody><tr>, <th scope="col">, no data-report-card
//   on the tile or list (Grep the PHP source block).
require_once "$root/helpers/upload.php"; // ORDESK_UPLOAD_MAX_BYTES, loaded by the page in production
require_once "$root/helpers/branch_records.php";
require_once "$root/helpers/permit_files.php"; // permit_files_dataset() used by br_catalog()
// CLI harness stub (same as tasks/audit-import-excel-ux/check.php:7): br_data asks for manage rights.
if (!function_exists('ordesk_can_manage_module')) { function ordesk_can_manage_module($m) { return true; } }
if (!function_exists('csrf_token')) { function csrf_token() { return 'cli'; } }
$list = br_permit_reference_list();
$expect = [
    ['Business Registration and Legal Documents', [['DTI Business Name Registration', 'DTI'], ['SEC Certificate of Registration', 'SEC'], ['BIR Certificate of Registration (Form 2303)', 'BIR']]],
    ['Local Government Unit (LGU) Permits', [['Barangay Business Clearance', 'Barangay'], ["Mayor's / Business Permit", 'BPLO'], ['Fire Safety Inspection Certificate', 'BFP'], ['Sanitary Permit', 'City Health Office'], ['Building / Occupancy Permit', 'OBO']]],
];
$actual = array_map(function ($g) { return [$g['title'], $g['rows']]; }, $list);
$ok(count($list) === 2 && count($list[0]['rows']) === 3 && count($list[1]['rows']) === 5, 'S2 reference list = 2 groups, 3 + 5 rows');
$ok($actual === $expect, 'S2 reference list exact titles, names, agencies');
$pf = $src('permit_files.php');
$i = strpos($pf, '$brPermitGroups=br_permit_reference_list()'); $j = strpos($pf, '</section><?php endif; ?>', (int)$i);
$ov = ($i === false || $j === false) ? '' : substr($pf, $i, $j - $i);
$ok($ov !== '' && strpos($ov, 'brBranchCount') === false, 'S2 overview has no brBranchCount tile (moved to Summary Totals, V2.911)');
$ok(substr_count($ov, '<caption>') === 1 && substr_count($ov, '<th scope="col">') === 2 && substr_count($ov, 'List of Permits') === 1 && strpos($ov, '<th>') === false, 'S2 overview List of Permits: caption + th scope=col (one table template, looped per group)');
$ok($ov !== '' && strpos($ov, 'data-report-card') === false, 'S2 overview has no data-report-card');

// Scenario 3: upload date reaches the client (fixture DB).
// - Create fixture DB ordesk_check_admdocs, ensure schema via the module's own *_ensure_schema / br_ensure_* calls.
// - Insert 1 branch record + attachments with created_at 2026-01-15, 2026-04-02, 2025-12-31.
// - br_data($db): each attachment carries createdAt; bucket by substr(createdAt,0,7) => 2026-01:1, 2026-04:1, 2025-12:1;
//   quarters 2026 Q1:1, Q2:1. (JS bucketing in branch_records.js must use the same YYYY-MM rule; assert the source
//   contains the createdAt slice, not a browser run.)
// - finally: DROP DATABASE ordesk_check_admdocs.
mysqli_report(MYSQLI_REPORT_OFF);
$conn = new mysqli('127.0.0.1', 'root', '');
if ($conn->connect_errno) { $ok(false, 'S3 local MySQL reachable'); exit(1); }
$fixture = 'ordesk_check_admdocs';
$conn->query("DROP DATABASE IF EXISTS `$fixture`");
try {
    $conn->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $conn->select_db($fixture); $conn->set_charset('utf8mb4');
    // Module has no *_ensure_schema for these tables; its migration is the schema source.
    $conn->multi_query(file_get_contents("$root/migrations/PATCH_V2_716_branch_records.sql"));
    do { if ($r = $conn->store_result()) $r->free(); } while ($conn->more_results() && $conn->next_result());
    $ok(br_ready($conn), 'S3 fixture schema ready');
    $cat = br_catalog();
    $branchKey = array_key_first($cat['branches']); $typeKey = array_key_first($cat['templates']);
    $rk = str_repeat('a', 64);
    $conn->query("INSERT INTO branch_record_profiles (branch_key,area,branch_code,branch_name,company_name,address,updated_by) VALUES ('$branchKey','A','C1','Branch','Co','Addr',1)");
    $conn->query("INSERT INTO branch_record_templates (type_key,name,fields_json,updated_by) VALUES ('$typeKey','Type','[]',1)"); // fk_br_template
    $conn->query("INSERT INTO branch_record_records (record_key,branch_key,type_key,document_year,fields_json,template_json,created_by,updated_by) VALUES ('$rk','$branchKey','$typeKey',2026,'{}','[]',1,1)");
    foreach (['2026-01-15', '2026-04-02', '2025-12-31'] as $n => $d) {
        $conn->query("INSERT INTO branch_record_attachments (record_key,document_name,document_year,original_filename,stored_name,mime_type,file_size,uploaded_by,created_at) VALUES ('$rk','Doc',2026,'f$n.pdf','stored$n.pdf','application/pdf',1,1,'$d 08:00:00')");
    }
    $data = br_data($conn);
    $rec = null; foreach ($data['records'] ?? [] as $x) if ($x['key'] === $rk) $rec = $x;
    $months = [];
    foreach ($rec['attachments'] ?? [] as $a) { $k = substr((string)($a['createdAt'] ?? ''), 0, 7); $months[$k] = ($months[$k] ?? 0) + 1; }
    ksort($months);
    $ok($months === ['2025-12' => 1, '2026-01' => 1, '2026-04' => 1], 'S3 br_data attachments carry createdAt, months 2025-12/2026-01/2026-04 = 1 each');
    $q = [];
    foreach ($months as $k => $c) if (substr($k, 0, 4) === '2026') { $qq = 'Q' . (int)ceil(((int)substr($k, 5, 2)) / 3); $q[$qq] = ($q[$qq] ?? 0) + $c; }
    $ok($q === ['Q1' => 1, 'Q2' => 1], 'S3 2026 quarters Q1:1, Q2:1');
} catch (Throwable $e) {
    $ok(false, 'S3 exception: ' . $e->getMessage());
} finally {
    $conn->select_db('information_schema');
    $conn->query("DROP DATABASE IF EXISTS `$fixture`");
}
$js = $src('assets/branch_records.js');
$ok(preg_match("/String\(a\.createdAt\|\|''\)\.slice\(0,7\)/", $js) === 1, 'S3 branch_records.js buckets by createdAt slice(0,7)');

exit($fail ? 1 : 0);
