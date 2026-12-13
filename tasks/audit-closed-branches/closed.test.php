<?php
// V2.1038: Closed branches + scheduled-only targets. Pure fixtures, no DB, no browser.
date_default_timezone_set('Asia/Manila');
require_once dirname(__DIR__, 2) . '/helpers/audit_calendar.php';
$n = 0; $id = 0;
function same($a, $b, $label) { global $n; $n++; if ($a !== $b) throw new RuntimeException($label . ': ' . json_encode([$a, $b])); }
// status CLOSED + no date = out (inactive). status CLOSED + date = a real visit (counts). Mirrors acal_load_rows.
function row($code, $month, $date = null, $closed = false) {
    global $id;
    $c = $closed ? 1 : 0;
    return ['id' => ++$id, 'schedule_year' => 2026, 'month_no' => $month, 'quarter_no' => (int) ceil($month / 3), 'branch_code' => $code, 'inventory_date' => $date, 'inventory_end_date' => null, 'inventory_text' => '',
        'status' => 'OPEN', 'closed_status' => $c, 'inactive' => ($c && $date === null) ? 1 : 0, 'area' => 'A1', 'company' => 'Co', 'type_group' => 'STORE', 'report_submitted_at' => null, 'closed_report_date' => null, 'closed_late' => 0];
}
function filt($months = []) { return ['months' => $months, 'quarters' => [], 'areas' => [], 'companies' => [], 'types' => [], 'statuses' => [], 'auditors' => [], 'q' => '', 'year' => 2026, 'years' => [2026]]; }
function run($rows, $f) { return acal_tc_summary(acal_kpi_rows($rows, $f), '2026-12-13', acal_tc_roster($rows, $f)); }

// 1. Closed row WITH a visit date still counts as a visit (SOUT Oct case); without a date it is out.
$rows = [row('SOUT', 10, '2026-10-14', true), row('SOUT', 11), row('HAB2', 10, null, true), row('HAB2', 3, '2026-03-04')];
$s = run($rows, filt([12]))['counts'];
same([$s['tc_target'], $s['tc_visited']], [1, 1], 'Q4 view: SOUT visited via its Closed-marked row; HAB2 closed = not a target');
$s = run($rows, filt())['counts'];
same($s['tc_team_visits'], 2, 'year team visits include the Closed-marked visit');
// 2. Scheduled-only: a branch is a target only in periods it has a counted row.
$rows = [row('SCDO', 3, '2026-03-23'), row('SCDO', 5, '2026-05-13'), row('SCDO', 9, '2026-09-16')];
same(run($rows, filt([12]))['counts']['tc_target'], 0, 'SCDO has no Q4 row so it is not a target in December');
same(run($rows, filt([3]))['counts']['tc_target'], 1, 'SCDO is a target in its scheduled quarter');
$y = run($rows, filt())['counts'];
same([$y['tc_target'], $y['tc_visited'], $y['tc_remaining']], [3, 3, 0], 'year view keeps every scheduled period');
// 3. Closed list + labels.
$rows = [row('HAB2', 3, '2026-03-04'), row('HAB2', 4, null, true), row('HAB2', 5, null, true), row('HAB2', 12, null, true),
    row('ALTC', 6, '2026-06-01'), row('ALTC', 7, null, true), row('ALTC', 8, null, true), row('ALTC', 12, '2026-12-02'),
    row('SOUT', 10, '2026-10-14', true), row('SOUT', 11),
    row('SMOC', 1, null, true), row('SMOC', 12, null, true), row('OGAL', 1, '2026-01-02')];
$by = []; foreach (acal_closed_branches($rows, '2026-12-13') as $c) $by[$c['b']] = $c;
same(array_keys($by), ['ALTC', 'HAB2', 'SMOC', 'SOUT'], 'only branches with closed rows are listed');
same($by['HAB2']['label'], 'Closed since April', 'HAB2 label');
same($by['ALTC']['label'], 'Closed Jul–Aug · reopened Dec', 'ALTC label');
same($by['SOUT']['label'], 'Oct visit counted (row marked Closed)', 'SOUT label');
same($by['SMOC']['label'], 'Closed all year', 'SMOC without any counted row, Jan to Dec');
same($by['HAB2']['last'], '2026-03-04', 'last visit');
// 4. Branch Overview: closed tag on rows, Closed filter also lists branches that have no counted row.
$sum = run($rows, filt());
$bo = acal_branch_overview($sum, '', 'closed', '', 1, acal_closed_branches($rows, '2026-12-13'));
same(array_column($bo['rows'], 'code'), ['ALTC', 'HAB2', 'SOUT', 'SMOC'], 'Closed filter rows (SMOC has no counted row, listed anyway)');
same($bo['closed'], 4, 'closed count');
$all = acal_branch_overview($sum, '', '', '', 1, acal_closed_branches($rows, '2026-12-13'));
same(isset($all['rows'][0]['closed_info']), true, 'rows carry closed_info');
same(in_array('SMOC', array_column($all['rows'], 'code'), true), false, 'closed-all-year branch is not in the 72-style roster');
echo "PASS closed branches: $n assertions; no DB or browser used.\n";
