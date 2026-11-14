<?php
// php tasks/audit-calendar-filters/check.php  (static + render only, no DB, no writes)
$root = dirname(__DIR__, 2);
$php = file_get_contents("$root/audit_calendar.php");
$js = file_get_contents("$root/assets/audit_calendar.js");
$fail = 0;
$ok = function ($cond, $msg) use (&$fail) { echo ($cond ? 'PASS ' : 'FAIL ') . $msg . "\n"; if (!$cond) $fail++; };

$ok(strpos($php, 'selected staff') === false, "no 'selected staff'");
// 1. old markup gone, bar used on all five workspaces, dashboard ids kept
foreach (['acalMore', 'acal-calendar-filters', 'bo-filters', 'fshell', 'More filters'] as $bad) $ok(strpos($php . $js, $bad) === false, "no '$bad'");
$ok(substr_count($php, 'function acal_filter_bar') === 1, 'acal_filter_bar defined once');
$ok(substr_count($php, 'acal_filter_bar([') === 3, 'bar called for calendar/schedule/records, branches, dashboard');
foreach (['acalFYear', 'acalFArea', 'acalFCo', 'acalFAud', 'acalFFrom', 'acalFTo', 'acalRepFs'] as $id) $ok(strpos($php, "'$id'") !== false && strpos($js, $id) !== false, "dashboard id $id in PHP and JS");
$ok(substr_count($php, "'id' => 'acalSearch'") === 2 && strpos($js, "getElementById('acalSearch')") !== false, 'acalSearch kept for "/" shortcut');

// 2. render the real functions with sample cfgs
function acal_h($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
foreach (['acal_multiselect', 'acal_filter_bar'] as $fn) {
    preg_match('/^function ' . $fn . '\(.*?^}/ms', $php, $m);
    eval($m[0]);
}
ob_start();
acal_filter_bar(['hidden' => ['view' => 'dashboard', 'workspace' => 'calendar'], 'summary' => 's', 'reset' => 'r', 'chips' => [['All', 'x', true]], 'hint' => 'h', 'controls' => [
    ['t' => 'search', 'id' => 'acalSearch', 'name' => 'q', 'label' => 'Search'],
    ['t' => 'select', 'id' => 'acalYear', 'name' => 'year', 'label' => 'Year', 'options' => [2026 => 2026], 'sel' => 2026],
    ['t' => 'ms', 'name' => 'auditors', 'label' => 'Staff', 'options' => [1 => 'A'], 'sel' => [], 'plural' => 'Staff']]]);
$a = ob_get_clean();
ob_start();
acal_filter_bar(['js' => true, 'summary_id' => 'acalRepFs', 'controls' => [['t' => 'date', 'id' => 'acalFFrom', 'label' => 'From']]]);
$b = ob_get_clean();
$ok(substr_count($a, 'class="acal-fbar"') === 1 && substr_count($a, 'type="search"') === 1, 'one bar, one search');
$ok(strpos($a . $b, '<details') === false && strpos($a . $b, ' hidden') === false, 'no details/hidden');
preg_match_all('/<label for="([^"]+)"/', $a . $b, $lab); preg_match_all('/ id="([^"]+)"/', $a . $b, $ids);
$ok($lab[1] && !array_diff($lab[1], $ids[1]), 'every label has a matching id');
$ok(strpos($a, 'name="auditors[]"') !== false && strpos($a, 'name="workspace" value="calendar"') !== false, 'auditors[] + hidden params kept');
$ok(strpos($b, '<form') === false && strpos($b, 'id="acalRepFs"') !== false && strpos($b, 'data-acal-fbar-js') !== false, 'dashboard bar: no form, summary id');

// 3. auditors param untouched
$ok(strpos(file_get_contents("$root/sidebar.php"), "auditors") !== false, 'sidebar still reads auditors');
$ok(strpos($js, 'auditors') !== false, 'auditors preset in JS still present');
exit($fail ? 1 : 0);
