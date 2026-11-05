<?php
require_once dirname(__DIR__, 2) . '/helpers/audit_calendar.php';
$root = dirname(__DIR__, 2);
$source = file_get_contents($root . '/audit_calendar.php');
$start = strrpos(substr($source, 0, strpos($source, '<!-- patch-v2.786-tc-branch-kpis -->')), '<?php if ($workspace !== \'report\'): ?>');
$end = strpos($source, '<div id="acalDashboardContent"', $start);
$template = substr($source, $start, $end - $start);
$kpis = ['tc_visited'=>3,'tc_remaining'=>3,'tc_planned'=>1,'tc_noschedule'=>2,'tc_submitted'=>2,'tc_closed'=>2,'tc_closed_late'=>1,'tc_blank_rows'=>1];
$checks = 0;
function verify($ok, $label) { global $checks; $checks++; if (!$ok) throw new RuntimeException($label); }
$rendered = [];
foreach (['calendar','schedule','records','report'] as $workspace) {
    ob_start(); eval('?>' . $template); $html = ob_get_clean();
    if ($workspace === 'report') { verify(trim($html) === '', 'report strip untouched'); continue; }
    preg_match_all('~<label>(.*?)</label>~', $html, $labels);
    verify($labels[1] === ['Visited Branch','Remaining Branch for visit','Submitted Report (initial)','Final / Close Report'], "$workspace labels/order");
    preg_match_all('~<strong>(.*?)</strong>~', $html, $values);
    verify($values[1] === ['3','3','2','2'], "$workspace counts");
    verify(str_contains($html, '1 planned - 2 not yet scheduled'), "$workspace partition");
    verify(str_contains($html, '1 inventory rows without a Branch Code'), "$workspace blank disclosure");
    $rendered[] = $html;
}
verify(count(array_unique($rendered)) === 1, 'same inputs same rendering');
$workspace = 'records'; $kpis['tc_blank_rows'] = 0;
ob_start(); eval('?>' . $template); $html = ob_get_clean();
verify(!str_contains($html, 'without a Branch Code'), 'no empty warning');
$before = file_get_contents($root . '/_codex_backups/V2_786_TC_Branch_KPIs_20261105/audit_calendar.php');
foreach (['ordesk_require_module_access','if (!af_allowed())','if (!af_coordinator() && $view', 'require_csrf_for_post();', '$rows = acal_apply_filters($allRows, $f);', '$kpis = acal_kpis($rows);', "$" . "calPayload['activities'] = [];"] as $guard) verify(substr_count($source,$guard) === substr_count($before,$guard) && str_contains($source,$guard), 'scope/guard ' . $guard);
echo "PASS template/scope: $checks assertions; actual PHP strip, no page request/DB/browser.\n";
