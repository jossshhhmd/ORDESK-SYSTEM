<?php
// Daily activity summary: totals helper + source guards. Run: php tasks/audit-daily-activity-summary/check.php (no DB)
$root = dirname(__DIR__, 2);
require_once "$root/helpers/audit_schedule_kpi.php";
$fail = 0;
$report = function ($name, $ok) use (&$fail) { echo ($ok ? 'PASS' : 'FAIL') . " $name\n"; if (!$ok) $fail = 1; };

// 1. totals
$t = ask_daily_totals([
    ['employee_id' => '5', 'source_staff_name' => 'A'],
    ['employee_id' => '5', 'source_staff_name' => 'A'],
    ['employee_id' => null, 'source_staff_name' => ' bob '],
]);
$report('1 ask_daily_totals counts', $t === ['n' => 3, 'm' => 2] && ask_daily_totals([]) === ['n' => 0, 'm' => 0]);

// 2. audit_calendar.php empty-state guard
$page = (string) file_get_contents("$root/audit_calendar.php");
$gate = strpos($page, 'ordesk_can_manage_audit_personnel()');
$rows = strpos($page, 'acx_rows(', $gate === false ? 0 : $gate);
$report('2 page strings + permission before acx_rows', $gate !== false && $rows !== false
    && strpos($page, 'Daily activities loaded') !== false
    && strpos($page, 'Schedule not imported yet. Please contact the Audit team.') !== false
    && strpos($page, 'No schedule yet.') !== false
    && strpos($page, 'acx_rows(') === $rows);

// 3. JS keys + version
$js = (string) file_get_contents("$root/assets/audit_calendar.js");
$keys = true;
// DEF/W nest braces (stop at ';'); VLAB/VUNIT are flat objects on one line (stop at braces).
foreach (['DEF' => '[^;]', 'W' => '.','VLAB' => '[^{}]', 'VUNIT' => '[^{}]'] as $v => $cls) $keys = $keys && preg_match('/\b' . $v . '\s*=\s*\{' . $cls . '*?\bact\s*:/s', $js) === 1;
$keys = $keys && preg_match('/PKEYS\s*=[^;]*[\'"]act[\'"]/s', $js) === 1;
$ver = preg_match('/audit_calendar\.js\?v=([\d.]+)/', $page, $m) ? version_compare($m[1], '2.867', '>') : false;
$report('3 JS act keys + version > 2.867', $keys && $ver);

exit($fail);
