<?php
// V2.904 Summary Schedule checks (no DB). Run: php tasks/summary-schedule/check.php
$root = dirname(__DIR__, 2);
require_once "$root/helpers/audit_schedule_kpi.php";
$sb = file_get_contents("$root/sidebar.php");
$ac = file_get_contents("$root/audit_calendar.php");
$ln = file_get_contents("$root/helpers/live_notifications.php");
$fv = file_get_contents("$root/helpers/audit_field_view.php");
$js = file_get_contents("$root/assets/audit_calendar.js");
$css = file_get_contents("$root/assets/audit_calendar.css");
$to = file_get_contents("$root/audit_time_off.php");
$fail = 0;
function check($name, $ok) { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
function between($s, $a, $b) { $i = strpos($s, $a); if ($i === false) return ''; $j = strpos($s, $b, $i + strlen($a)); return substr($s, $i, $j === false ? null : $j - $i); }

// S1 labels
$old = ['>Audit Schedule<', 'View Audit Schedule', 'Schedule Monitoring'];
foreach (['sidebar.php' => $sb, 'audit_calendar.php' => $ac, 'helpers/live_notifications.php' => $ln] as $f => $src) {
    $hit = array_filter($old, function ($o) use ($src) { return strpos($src, $o) !== false; });
    check("S1 no old schedule labels in $f", !$hit);
}
check('S1 sidebar link is Summary Schedule', strpos($sb, '">Summary Schedule</a>') !== false);
check('S1 My Summary Schedule in audit_calendar.php + audit_field_view.php', strpos($ac, 'My Summary Schedule') !== false && strpos($fv, 'My Summary Schedule') !== false);
check('S1 Audit Overview tab keeps AUDIT_CALENDAR_REVIEW', preg_match('/data-live-badge="AUDIT_CALENDAR_REVIEW".{0,200}>Audit Overview</', $ac) === 1);
check('S1 main filter bar guarded by workspace records', preg_match('/\$workspace === \'records\' && !\$createPage\)?:.{0,1500}acal_filter_bar\(\[/s', $ac) === 1);
check('S1 filter clear-list for calendar/schedule/create', preg_match('/in_array\(\$workspace, \[\'calendar\', \'schedule\', \'create\'\], true\)\) \{ \$f\[\'q\'\] = \'\';.*\'quarters\'.*\'months\'.*\'companies\'/', $ac) === 1);

// S2 ask_attendance
$r = ask_attendance([
    ['date' => '2026-11-02', 'employee_id' => 1, 'text' => 'Inventory at branch'],
    ['date' => '2026-11-02', 'employee_id' => 1, 'text' => 'Leave with pay'],
    ['date' => '2026-11-03', 'employee_id' => 1, 'text' => 'Leave without pay'],
    ['date' => '2026-11-04', 'employee_id' => 1, 'text' => 'Absent'],
    ['date' => '2026-11-05', 'employee_id' => 1, 'text' => 'RD'],
    ['date' => '2026-11-08', 'employee_id' => 1, 'text' => 'Inventory at branch'],
    ['date' => '2026-11-06', 'employee_id' => null, 'text' => 'Inventory at branch'],
], '2026-11-02', '2026-11-14');
check('S2 Mon-Sat days in range = 12', $r['days'] === 12);
check('S2 ACT+LV same day = present; LWOP = leave; ABS = absent; Sunday + RD ignored', ($r['by'][1] ?? $r['by']['1'] ?? null) === ['present' => 1, 'leave' => 1, 'absent' => 1]);
check('S2 null employee counted as unlinked', $r['unlinked'] === 1 && count($r['by']) === 1);

// S3 static
$od = between($js, 'function openDay(date) {', '/* ---------- add / edit drawer');
check('S3 openDay renders into dayPanel, no show(', $od !== '' && strpos($od, 'show(') === false && strpos($od, 'dayPanel') !== false && strpos($od, 'dayPanelTitle') !== false);
preg_match_all('/\.day2\{[^}]*min-height:(\d+)px/', $css, $m);
check('S3 .day2 min-height <= 72px', $m[1] && max($m[1]) <= 72);
check('S3 chips use slice(0, 2)', strpos($js, 'items.slice(0, 2).map(r => chip(r, date))') !== false);
$bo = between($ac, "'hidden' => ['workspace' => 'branches']", ']);');
check('S3 Branch Overview controls: companies, from, to', strpos($bo, "'name' => 'companies'") !== false && strpos($bo, "'name' => 'from'") !== false && strpos($bo, "'name' => 'to'") !== false);
check('S3 Branch Overview has no quarters control or tc-visit-records', $bo !== '' && strpos($bo, "'quarters'") === false && strpos($bo, 'tc-visit-records') === false);
preg_match_all('/audit_calendar\.(?:css|js)\?v=([\d.]+)/', $ac . $to, $v);
check('S3 asset ?v= bumped (all 2.922, none 2.900/2.903/2.907/2.908/2.909)', count($v[1]) >= 3 && array_unique($v[1]) === ['2.922']);

echo $fail ? "$fail FAILED\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
