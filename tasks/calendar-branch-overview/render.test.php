<?php
// V2.795 Branch Overview: render only the real template block, no session or DB.
function acal_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function acal_multiselect($name, $label) { echo '<div class="form-group ms-field" data-name="' . acal_h($name) . '"><label>' . acal_h($label) . '</label></div>'; }
function acal_filter_bar($c) {}
require_once __DIR__ . '/../../helpers/audit_calendar.php';
function check($ok, $label) { if (!$ok) throw new Exception('FAIL: ' . $label); }
$source = file_get_contents(__DIR__ . '/../../audit_calendar.php');
$start = strpos($source, '<!-- patch-v2.795-branch-overview -->');
$end = strpos($source, '<?php else: /* report */ ?>', $start);
check($start !== false && $end !== false, 'template markers');
$template = substr($source, $start, $end - $start);

function render($bo, $kpi = '', $group = '', $q = '') {
    global $template;
    $f = ['year' => 2026, 'years' => [2026, 2025], 'quarters' => [], 'months' => [], 'companies' => [], 'q' => $q];
    $recordsAllYears = true; $boGroup = $group; $boKpi = $kpi;
    $boUrl = function ($k = '', $p = 1) { return 'audit_calendar.php?workspace=branches&kpi=' . $k . '&page=' . $p; };
    ob_start(); eval('?>' . $template); return ob_get_clean();
}
function period($code, $group, $p, array $dates, $closed = false) {
    $vd = []; foreach ($dates as $d) $vd[$d] = [7];
    return ['code' => $code, 'group' => $group, 'year' => 2026, 'period' => $p, 'month' => (int)substr($p, 1), 'company' => $code . ' <Co>', 'area' => 'M&M', 'visited' => (bool)$dates, 'planned' => false,
        'submitted' => (bool)$dates, 'closed' => $closed, 'closed_late' => $closed, 'visit_dates' => $vd, 'visit_count' => count($dates), 'rows' => [['company' => $code . ' <Co>', 'area' => 'M&M']]];
}
$sum = ['groups' => [period('<script>x</script>', 'OCAMPOS', 'M10', ['2026-10-14', '2026-10-27'], true), period('SWAY', 'SW', 'Q4', []), period('SWAY', 'SW', 'Q3', ['2026-08-01'])], 'counts' => ['tc_target' => 3, 'tc_coverage_reason' => '']];
$html = render(acal_branch_overview($sum, '', '', '', 1));
check(!str_contains($html, '<script>x'), 'escape branch code');
check(str_contains($html, '&lt;script&gt;x') && str_contains($html, '&lt;Co&gt;'), 'escaped data retained');
check(substr_count($html, '<details class="bo-row') === 2, 'one expandable row per unique branch');
check(str_contains($html, 'Total branches') && str_contains($html, 'Repeat-visited'), 'cards present');
check(str_contains($html, '100%') && str_contains($html, '2 of 2 branches visited at least once'), 'percentage text');
check(str_contains($html, '3 team visits') && !str_contains($html, 'tc-cov-note') && !str_contains($html, 'tc-cov-chips') && !str_contains($html, 'tc-cov-bar') && !str_contains($html, 'Ocampos branches count monthly'), 'team visits in one stat line; note, chips and bar removed');
check(str_contains($html, 'Oct 27, 2026') && str_contains($html, 'Not yet visited') === false, 'latest visit date');
check(str_contains($html, 'Closed late') && str_contains($html, 'Oct 27, 2026'), 'period history evidence');
check(str_contains($html, 'Page 1 of 1 · 20 branches per page') && !str_contains($html, '>Next</a>'), 'pagination single page');
check(str_contains($html, 'name="workspace" value="branches"') && str_contains($html, '<option value="all" selected>All years</option>'), 'filter defaults');
check(!str_contains($html, 'Expand page') && !str_contains($html, 'x-data'), 'no page-wide expand / alpine');
check(str_contains($html, 'id="acalKpiDetails"'), 'reuses scoped KPI styling root');
$html = render(acal_branch_overview($sum, '', 'remaining', 'nomatch', 1), 'remaining', '', 'nomatch');
check(str_contains($html, 'No branch matches this card and search') && str_contains($html, 'Show all branches') && str_contains($html, 'aria-current="true"'), 'no-match state keeps totals');
$html = render(['available' => false, 'reason' => 'No imported schedule found for the selected year']);
check(str_contains($html, 'Branch coverage unavailable') && str_contains($html, 'No imported schedule found') && !str_contains($html, 'No target branches'), 'unavailable state');
$html = render(acal_branch_overview(['groups' => [], 'counts' => ['tc_target' => 0, 'tc_coverage_reason' => '']], '', '', '', 1));
check(str_contains($html, 'No target branches') && !str_contains($html, '100%'), 'zero targets state');
$html = render(acal_branch_overview(['groups' => [period('OBIC', 'OCAMPOS', 'M10', []), period('OBIC', 'SW', 'Q4', [])], 'counts' => ['tc_target' => 2, 'tc_coverage_reason' => '']], '', '', '', 1));
check(str_contains($html, 'Group conflict'), 'conflict badge');
$html = render(acal_branch_overview($sum, '', '', '', 1));
check(str_contains($html, '<strong>2</strong> visits') && str_contains($html, '<strong>1</strong> visit<') && !str_contains($html, '>x2<') && !str_contains($html, 'x2'), 'readable visit counts, no xN');
check(str_contains($html, '<b>Initial</b>') && str_contains($html, '<b>Final</b>') && str_contains($html, 'class="bo-hist">History') && substr_count($html, 'class="bo-full"') === 2, 'labeled reports, History text, full name in history');
// V2.801: filters fold into a native disclosure, closed on every load; scope and escaped search stay visible.
$html = render(acal_branch_overview($sum, '', '', '<b>"x"', 1), '', '', '<b>"x"');
check(preg_match('~<details class="bo-filters">\s*<summary>(.*?)</summary>\s*<form method="get"[^>]*action="audit_calendar.php">(.*?)</form>\s*</details>~s', $html, $m) === 1, 'filters folded in closed native details, form after summary');
check(!preg_match('~<(input|select|button|a|form)\b~', $m[1]) && str_contains($m[1], 'Filters'), 'summary holds only the label');
check(str_contains($m[2], 'name="workspace" value="branches"') && str_contains($m[2], 'name="group"') && str_contains($m[2], 'name="year"') && str_contains($m[2], 'data-name="quarters"') && str_contains($m[2], 'data-name="months"') && str_contains($m[2], 'name="q" value="&lt;b&gt;&quot;x&quot;"') && str_contains($m[2], 'href="audit_calendar.php?workspace=branches">Reset'), 'GET fields and Reset unchanged');
check(preg_match('~<p class="bo-scope"><strong>All groups · All years · All periods</strong> · 2 unique branches · Search “&lt;b&gt;&quot;x&quot;”</p>~', $html) === 1 && !str_contains($html, '<b>"x"'), 'escaped applied scope visible while folded');
check(substr_count($html, '>All groups · All years · All periods<') === 1 && str_contains($html, '<h2 id="boCoverage">Branch coverage</h2>'), 'scope heading not repeated in coverage');
$html = render(acal_branch_overview($sum, '', '', '', 1));
check(substr_count($html, '<ol class="bo-periods">') === 2 && substr_count($html, '<li class="bo-period">') === 3 && !str_contains($html, 'tw:md:grid-cols-2'), 'history period grid follows content width');
echo "PASS 7 Branch Overview render scenarios: escaping, rows, cards, states, filters, folded filter disclosure, no Alpine dependency.\n";
