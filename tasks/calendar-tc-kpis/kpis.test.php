<?php
require_once dirname(__DIR__, 2) . '/helpers/audit_calendar.php';

$baselinePath = dirname(__DIR__, 2) . '/_codex_backups/V2_786_TC_Branch_KPIs_20261105/helpers/audit_calendar.php';
$source = file_get_contents($baselinePath);
$start = strpos($source, "if (!function_exists('acal_kpis'))");
$end = strpos($source, "if (!function_exists('acal_area_coverage'))", $start);
eval(str_replace('acal_kpis', 'baseline_kpis', substr($source, $start, $end - $start)));

$checks = 0;
function expect_same($actual, $expected, $label) {
    global $checks;
    $checks++;
    if ($actual !== $expected) throw new RuntimeException($label . ': ' . json_encode([$actual, $expected]));
}
function fixture_row($branch, $date = null, $status = 'OPEN', $submitted = null, $closed = null, $end = null) {
    // V2.787: KPIs now count per branch-period, so letters map to real Ocampos branches inside one month (same expectations as V2.786).
    $map = ['A' => 'OGAL', 'B' => 'OBIC', 'C' => 'OMEG', 'D' => 'OFAR', 'E' => 'OMOA', 'F' => 'ORMI', 'L' => 'OFJI', 'TODAY' => 'OGAL', 'MULTI' => 'OBIC', 'BAD' => 'OMEG', 'ZERO' => 'OFAR'];
    $branch = $map[strtoupper(trim($branch))] ?? $branch;
    return ['schedule_year' => 2026, 'month_no' => 11, 'quarter_no' => 4, 'branch_code' => $branch, 'inventory_date' => $date, 'inventory_end_date' => $end, 'status' => $status, 'report_submitted_at' => $submitted, 'closed_report_date' => $closed, 'closed_late' => 0];
}
function check_counts($rows, $expected, $label) {
    $k = acal_kpis($rows, '2026-11-05');
    foreach (baseline_kpis($rows) as $key => $value) expect_same($k[$key], $value, "$label legacy $key");
    foreach ($expected as $key => $value) expect_same($k['tc_' . $key] ?? null, $value, "$label $key");
    expect_same($k['tc_remaining'], $k['tc_planned'] + $k['tc_noschedule'], "$label partition");
    return $k;
}

// Group 1: branch coverage, date/evidence boundaries and unchanged legacy slot counts.
$rows = [fixture_row('A', '2026-11-01', 'CLOSED', '2026-11-02', '2026-11-03'), fixture_row(' a ', '2027-01-02', 'PLANNED'), fixture_row('B', '2026-12-01', 'PLANNED'), fixture_row('C'), fixture_row('D', '2026-11-01', 'REPORTING', '2026-11-02'), fixture_row('E', null, 'CHECK'), fixture_row('F', '2026-11-01', 'CLOSED', null, '2026-11-03'), fixture_row(' ', '2026-11-01', 'CLOSED', '2026-11-02', '2026-11-03')];
$rows[0]['closed_late'] = 1;
$k = check_counts($rows, ['visited' => 3, 'remaining' => 3, 'planned' => 1, 'noschedule' => 2, 'submitted' => 2, 'closed' => 2, 'closed_late' => 1, 'blank_rows' => 1], 'mixed');
$duplicate = array_merge($rows, [$rows[0], $rows[0], fixture_row('B')]);
$d = acal_kpis($duplicate, '2026-11-05');
foreach ($k as $key => $value) if (str_starts_with($key, 'tc_')) expect_same($d[$key], $value, "duplicates $key");
check_counts([], ['visited' => 0, 'remaining' => 0, 'planned' => 0, 'noschedule' => 0, 'submitted' => 0, 'closed' => 0, 'blank_rows' => 0], 'empty');
check_counts([fixture_row('TODAY', '2026-11-05', 'PLANNED'), fixture_row('MULTI', '2026-11-01', 'PLANNED', null, null, '2026-11-06'), fixture_row('BAD', '2026-02-30', 'CHECK'), fixture_row('ZERO', '0000-00-00', 'CHECK')], ['visited' => 0, 'remaining' => 4, 'planned' => 2, 'noschedule' => 2], 'boundaries');
check_counts([fixture_row('L', null, 'CLOSED', null, '2026-11-02')], ['visited' => 0, 'remaining' => 1, 'submitted' => 0, 'closed' => 1], 'no inferred evidence');
check_counts([$rows[2], $rows[3]], ['visited' => 0, 'remaining' => 2, 'submitted' => 0, 'closed' => 0], 'filtered subset');
echo "PASS counting: $checks assertions; no DB or browser used.\n";
