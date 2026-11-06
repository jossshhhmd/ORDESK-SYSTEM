<?php
// V2.787 KPI cadence: Ocampos monthly / SW quarterly branch-period counting. Synthetic rows only; no DB or browser.
require_once dirname(__DIR__, 2) . '/helpers/audit_calendar.php';

$baselinePath = dirname(__DIR__, 2) . '/_codex_backups/V2_787_KPI_Cadence_20261106/helpers/audit_calendar.php';
$source = file_get_contents($baselinePath);
$start = strpos($source, "if (!function_exists('acal_kpis'))");
$end = strpos($source, "if (!function_exists('acal_area_coverage'))", $start);
eval(str_replace('acal_kpis', 'baseline_kpis', substr($source, $start, $end - $start)));

$checks = 0;
function same($actual, $expected, $label) {
    global $checks;
    $checks++;
    if ($actual !== $expected) throw new RuntimeException($label . ': ' . json_encode([$actual, $expected]));
}
function row($code, $month, $date = null, $extra = []) {
    return $extra + ['branch_code' => $code, 'schedule_year' => 2026, 'month_no' => $month, 'quarter_no' => $month ? (int) ceil($month / 3) : 0,
        'inventory_date' => $date, 'inventory_end_date' => null, 'status' => $date ? 'CLOSED' : 'OPEN', 'report_submitted_at' => null,
        'closed_report_date' => null, 'closed_late' => 0, 'inactive' => 0, 'area' => 'MM1', 'company' => 'X', 'type_group' => 'REGULAR',
        'auditor_ids' => [], 'remarks' => ''];
}
function tc($rows) {
    $k = acal_kpis($rows, '2026-11-05');
    foreach (baseline_kpis($rows) as $key => $value) if (!str_starts_with($key, 'tc_')) same($k[$key], $value, "legacy $key");
    same($k['tc_remaining'], $k['tc_planned'] + $k['tc_noschedule'], 'remaining partition');
    return $k;
}
$noFilter = ['months' => [], 'quarters' => [], 'areas' => [], 'companies' => [], 'types' => [], 'statuses' => [], 'auditors' => [], 'q' => ''];

// Group 1: cadence. Ocampos counts per month, SW (incl. its Stock Control) per quarter, duplicates collapse inside one period only.
same(acal_branch_group('OGAL'), 'OCAMPOS', 'OGAL group');
same(acal_branch_group(' bali '), 'SW', 'BALI group');
same(acal_branch_group('SM-OCAMPOS'), 'OCAMPOS', 'Stock Control Ocampos');
same(acal_branch_group('SM-SW'), 'SW', 'Stock Control SW');
same(acal_branch_group('ZZZ-UNKNOWN'), '', 'unknown group');
same(tc([row('OGAL', 1, '2026-01-10'), row('OGAL', 2, '2026-02-10')])['tc_visited'], 2, 'Ocampos Jan+Feb');
same(tc([row('BALI', 1, '2026-01-10'), row('BALI', 2, '2026-02-10')])['tc_visited'], 1, 'SW Jan+Feb in Q1');
same(tc([row('BALI', 1, '2026-01-10'), row('BALI', 4, '2026-04-10')])['tc_visited'], 2, 'SW Q1+Q2');
same(tc([row('SM-OCAMPOS', 1, '2026-01-10'), row('SM-OCAMPOS', 2, '2026-02-10'), row('SM-SW', 1, '2026-01-10'), row('SM-SW', 2, '2026-02-10')])['tc_visited'], 3, 'Stock Control split despite shared company');
same(tc([row('OGAL', 1, '2026-01-10'), row('OGAL', 1, '2026-01-10'), row('ogal ', 1, '2026-01-12')])['tc_visited'], 1, 'same-period duplicates');
same(tc([row('OGAL', 1, '2026-01-10'), row('OGAL', 1, '2026-01-10', ['schedule_year' => 2027])])['tc_visited'], 2, 'years stay separate');
$k = tc([row('OGAL', 1, '2026-01-10'), row('OGAL', 2), row('OGAL', 12, '2026-12-01', ['status' => 'PLANNED'])]);
same([$k['tc_visited'], $k['tc_remaining'], $k['tc_planned'], $k['tc_noschedule']], [1, 2, 1, 1], 'Jan visited, Feb unscheduled, Dec planned');
$k = tc([row('BALI', 1), row('BALI', 2, '2026-02-10')]);
same([$k['tc_visited'], $k['tc_remaining']], [1, 0], 'SW visit inside the quarter beats an undated sibling');
$k = tc([row('ZZZ-UNKNOWN', 1, '2026-01-10'), row('OGAL', 0, '2026-01-10'), row('BALI', 0, null, ['quarter_no' => 2]), row(' ', 1, '2026-01-10')]);
same([$k['tc_unresolved_rows'], $k['tc_blank_rows'], $k['tc_visited'], $k['tc_remaining']], [2, 1, 0, 1], 'unknown group / monthless Ocampos excluded, monthless SW quarter kept');
$k = tc([row('OGAL', 1, '2026-01-10', ['report_submitted_at' => '2026-01-12', 'closed_report_date' => '2026-01-20', 'closed_late' => 1]), row('OGAL', 1, '2026-01-10'),
    row('OGAL', 2, null, ['closed_report_date' => '2026-02-20']), row('OGAL', 3, '2026-11-05', ['status' => 'PLANNED'])]);
same([$k['tc_submitted'], $k['tc_closed'], $k['tc_closed_late'], $k['tc_visited'], $k['tc_planned']], [1, 2, 1, 1, 1], 'report evidence per period, closing infers no visit, today is not visited');

// Group 2: scope. Same filters as the list except the period, which follows each group's cadence.
$all = [row('OGAL', 1, '2026-01-10'), row('OGAL', 2), row('BALI', 1, '2026-01-10'), row('BALI', 0, null, ['quarter_no' => 1]), row('BALI', 4, '2026-04-10'),
    row('OBIC', 2, null, ['area' => 'OTHER']), row('OMEG', 2, null, ['inactive' => 1])];
$feb = ['months' => [2]] + $noFilter;
$kr = acal_kpi_rows($all, $feb);
same(array_map(function ($r) { return $r['branch_code'] . $r['month_no']; }, $kr), ['OGAL2', 'BALI1', 'BALI0', 'OBIC2'], 'February: Ocampos Feb only, SW whole Q1, inactive dropped');
$k = acal_kpis(acal_apply_filters($all, $feb), '2026-11-05', $kr);
same([$k['tc_visited'], $k['tc_remaining']], [1, 2], 'February KPI: SW Q1 visited in Jan, OGAL+OBIC Feb remaining');
same(count(acal_kpi_rows($all, ['areas' => ['MM1']] + $feb)), 3, 'non-period filters still apply');
same(count(acal_kpi_rows($all, ['months' => [1], 'quarters' => [2]] + $noFilter)), 0, 'disjoint month+quarter gives nothing');
same(count(acal_kpi_rows($all, $noFilter)), 6, 'no period filter keeps every active row');
// The list/export filter: disjoint selections show nothing, a month selection keeps the undated quarterly row of its quarter.
same(count(acal_apply_filters($all, ['months' => [1], 'quarters' => [2]] + $noFilter)), 0, 'list disjoint selection');
same(array_map(function ($r) { return $r['branch_code'] . $r['month_no']; }, acal_apply_filters($all, $feb)), ['OGAL2', 'BALI0', 'OBIC2'], 'list February');
same(count(acal_apply_filters($all, ['quarters' => [1]] + $noFilter)), 5, 'list Q1 unchanged');
same(count(acal_apply_filters($all, ['months' => [1, 4]] + $noFilter)), 4, 'list Jan+Apr: dated rows + Q1 undated');

echo "PASS cadence: $checks assertions; no DB or browser used.\n";
