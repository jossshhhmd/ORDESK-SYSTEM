<?php
// In-memory fixtures, no DB writes. Run: php check.php
$root = dirname(__DIR__, 2);
$fail = 0;
function ok(string $name, bool $cond): void { global $fail; echo ($cond ? 'PASS' : 'FAIL') . " $name\n"; if (!$cond) $fail++; }
$page = file_get_contents("$root/audit_calendar.php");
$js = file_get_contents("$root/assets/audit_calendar.js");
$css = file_get_contents("$root/assets/audit_calendar.css");

// S1 static PHP
$a = strpos($page, '$dbTabs = ');
$b = strpos($page, 'assets/audit_calendar.js?v=');
$blk = ($a !== false && $b !== false) ? substr($page, $a, $b - $a) : '';
ok('S1 dashboard block found', $blk !== '');
foreach (['Functional Assignment', 'H.O Assignment', 'Onsite Assignment', 'No. of Branch', 'Visited Branch', 'Branch for Visit', 'Accomplishment'] as $l)
    ok("S1 card label $l", str_contains($blk, "'$l'"));
ok('S1 dbLink visited + remaining', str_contains($blk, "\$dbLink('visited')") && str_contains($blk, "\$dbLink('remaining')"));
ok('S1 no repeat card in dashboard block', !str_contains($blk, "'repeat'") && !str_contains($blk, 'Repeat'));
ok('S1 assignment row inside $repKpi !== null', (bool) preg_match('/<\?php if \(\$repKpi !== null\): \?>(?:(?!<\?php endif).)*Functional Assignment(?:(?!<\?php endif).)*H\.O Assignment(?:(?!<\?php endif).)*Onsite Assignment/s', $blk));
ok('S1 fun/fap/hod sections only when $repKpi !== null', (bool) preg_match("/\\\$repKpi !== null \\? \\['fun' => \\['fun', 'fap'\\], 'hod' => \\['hod'\\]\\] : \\[\\]/", $blk));
ok('S1 ask_kpi_data only behind $repKpi', substr_count($page, 'ask_kpi_data(') === 1 && (bool) preg_match('/\$repKpi = \$canManage && [^;]*\? ask_kpi_data\([^;]*: null;/', $page));
// Raw echo of a variable in the new KPI strip + drill host. $dbDk/$w are exempt: they iterate literal panel keys (fun/fap/hod/brd/acc).
$k0 = strpos($blk, 'acal-kpis');
preg_match_all('/echo\s+\$(\w+)\s*;/', $k0 === false ? '' : substr($blk, $k0), $m);
$raw = array_values(array_diff($m[1], ['dbDk', 'w']));
ok('S1 no raw echo of a variable (' . implode(',', $raw) . ')', !$raw);

// S2 parity, fixture through the real helpers (catalog is static, no DB)
require_once "$root/helpers/audit_calendar.php";
$row = fn($code, $mo, $y, $s, $e, $who) => ['id' => crc32($code . $mo), 'branch_code' => $code, 'month_no' => $mo, 'quarter_no' => 0, 'schedule_year' => $y, 'inventory_date' => $s, 'inventory_end_date' => $e,
    'area' => 'A1', 'company' => 'C1', 'type_group' => '', 'status' => '', 'remarks' => '', 'inactive' => 0, 'physical_by' => $who];
$rows = [$row('STAR', 3, 2026, '2026-03-10', '2026-03-12', 'Ana Cruz'), $row('SWASIA', 5, 2026, '', '', ''), $row('OFAR', 10, 2026, '2026-10-05', '2026-10-06', '') + ['reporting_by' => 'Ben Lim']];
$f = ['months' => [], 'quarters' => [], 'areas' => [], 'companies' => [], 'types' => []];
$roster = acal_tc_roster($rows, $f);
ok('S2 roster available', !empty($roster['available']));
$sum = acal_tc_summary($rows, '2026-12-31', $roster);
$bo = acal_branch_overview($sum);
$dr = acal_dash_branch_rows($sum);
$codes = array_unique(array_column($dr, 'b'));
$vis = array_unique(array_column(array_filter($dr, fn($r) => $r['v']), 'b'));
ok('S2 distinct b == overview total (' . count($codes) . '/' . ($bo['total'] ?? '?') . ')', count($codes) === ($bo['total'] ?? -1) && $bo['total'] === 3);
ok('S2 visited equal (' . count($vis) . '/' . ($bo['visited'] ?? '?') . ')', count($vis) === ($bo['visited'] ?? -1) && $bo['visited'] === 2);
ok('S2 visited + for visit == total', count($vis) + (count($codes) - count($vis)) === $bo['total'] && $bo['visited'] + $bo['remaining'] === $bo['total'] && count($codes) - count($vis) === $bo['remaining']);
$q1 = array_values(array_filter($dr, fn($r) => $r['b'] === 'STAR' && $r['p'] === 'Q1'));
ok('S2 March SW visit lands in Q1 (m=0, v=1, date kept)', count($q1) === 1 && $q1[0]['m'] === 0 && $q1[0]['v'] === 1 && $q1[0]['d'] === ['2026-03-10'] && $q1[0]['g'] === 'SW' && $q1[0]['y'] === 2026);
ok('S2 staff per visit date (physical), area/company carried', count($q1) === 1 && $q1[0]['sd'] === ['2026-03-10' => [['Ana Cruz'], []]] && $q1[0]['a'] === 'A1' && $q1[0]['c'] === 'C1');
$oc = array_values(array_filter($dr, fn($r) => $r['b'] === 'OFAR' && $r['p'] === 'M10'));
ok('S2 Ocampos Oct visit is M10, m=9', count($oc) === 1 && $oc[0]['m'] === 9 && $oc[0]['v'] === 1 && $oc[0]['g'] === 'OCAMPOS');
ok('S2 reporting-only staff kept (blank Physical, V2.896)', count($oc) === 1 && $oc[0]['sd'] === ['2026-10-05' => [[], ['Ben Lim']]]);
ok('S2 JS Staff cell splits Physical/Reporting + follows date filter', str_contains($js, 'const brStaff=') && str_contains($js, 'filter(inDates).forEach'));
ok('S2 [] when roster unavailable', acal_dash_branch_rows(acal_tc_summary($rows, '2026-12-31')) === []);
$rr = file_get_contents("$root/helpers/audit_calendar.php");
$p = strpos($rr, 'function acal_report_rows(');
ok("S2 acal_report_rows carries 'g' =>", $p !== false && str_contains(substr($rr, $p, 6000), "'g' =>"));

// S3 static JS/CSS + old check
ok('S3 RFS per key + use() sets rF', str_contains($js, 'RFS={}') && (bool) preg_match('/const use=w=>\{[^}]*rF=RFS\[/', $js));
ok('S3 single kpiCalc feeds cards and fun', substr_count($js, 'function kpiCalc(') === 1 && str_contains($js, "kpiCalc('kpi')") && str_contains($js, 'fun:hs.size+os.size'));
ok('S3 data-drill-back + replaceState + data-fw', str_contains($js, 'data-drill-back') && str_contains($js, 'replaceState') && str_contains($js, 'data-fw'));
ok('S3 ?kpi whitelist', (bool) preg_match("/get\\('kpi'\\)/", $js) && str_contains($js, 'KNAME'));
ok('S3 ?v=2.904 js+css (audit_calendar.php)', str_contains($page, 'audit_calendar.css?v=2.904') && str_contains($page, 'audit_calendar.js?v=2.904'));
ok('S3 audit_time_off css ?v=2.904', str_contains(file_get_contents("$root/audit_time_off.php"), 'audit_calendar.css?v=2.904'));
ok('S3 css .acal-kpis + aria-pressed + focus-visible', str_contains($css, '.acal-kpis') && str_contains($css, 'aria-pressed') && str_contains($css, 'focus-visible'));
exec('"' . PHP_BINARY . '" ' . escapeshellarg("$root/tasks/audit-calendar-download-report/check.php"), $out, $rc);
echo implode("\n", $out) . "\n";
ok('S3 download-report check exit 0', $rc === 0);
exit($fail ? 1 : 0);
