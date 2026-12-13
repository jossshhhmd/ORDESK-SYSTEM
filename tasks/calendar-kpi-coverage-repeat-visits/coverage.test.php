<?php
// V2.794: pure fixtures for roster coverage + team repeat visits (3 scenario groups). No DB, no browser.
require_once dirname(__DIR__, 2) . '/helpers/audit_calendar.php';
$n = 0; $id = 0;
function same($a, $b, $label) { global $n; $n++; if ($a !== $b) throw new RuntimeException($label . ': ' . json_encode([$a, $b])); }
function row($code, $month, $date = null, $end = null, $inactive = 0) {
    global $id;
    return ['id' => ++$id, 'schedule_year' => 2026, 'month_no' => $month, 'quarter_no' => (int) ceil($month / 3), 'branch_code' => $code, 'inventory_date' => $date, 'inventory_end_date' => $end,
        'status' => 'OPEN', 'inactive' => $inactive, 'area' => 'A1', 'company' => 'Co', 'type_group' => 'STORE', 'report_submitted_at' => null, 'closed_report_date' => null, 'closed_late' => 0];
}
function filt($months = []) { return ['months' => $months, 'quarters' => [], 'areas' => [], 'companies' => [], 'types' => [], 'statuses' => [], 'auditors' => [], 'q' => '', 'year' => 2026, 'years' => [2026]]; }
function run($rows, $f) { $r = acal_tc_roster($rows, $f); return acal_tc_summary(acal_kpi_rows($rows, $f), '2026-11-05', $r); }
$oc = ['OGAL', 'OBIC', 'OMEG', 'OFAR', 'OMOA', 'ORMI', 'OFJI'];

// Group 1: all seven visited, OBIC revisited by another auditor on another date. Duplicates, same-day and ranges add nothing.
$rows = [];
foreach ($oc as $i => $c) $rows[] = row($c, 10, '2026-10-0' . ($i + 1));
$rows[] = row('OBIC', 10, '2026-10-20');
$rows[] = row('OBIC', 10, '2026-10-20');          // same start date, second auditor / duplicate record
$rows[] = row('OGAL', 10, '2026-10-01', '2026-10-01');
$s = run($rows, filt([10]))['counts'];
same([$s['tc_target'], $s['tc_visited'], $s['tc_remaining'], $s['tc_coverage']], [7, 7, 0, 100.0], 'g1 coverage');
same([$s['tc_team_visits'], $s['tc_repeat_visits']], [8, 1], 'g1 frequency');
same(run($rows, filt([10]))['groups']['OCAMPOS|OBIC|2026|M10']['visit_count'], 2, 'g1 OBIC x2');
$r2 = $rows; $r2[0]['inventory_end_date'] = '2026-10-03';   // continuous range counts once
same(run($r2, filt([10]))['counts']['tc_team_visits'], 8, 'g1 range once');

// Group 2 (V2.1038 scheduled-only, John 2026-12-13): OFJI has no October row (only September) -> NOT a target in October. A revisit cannot compensate. CLOSED row removes it.
$rows = [];
foreach (array_slice($oc, 0, 6) as $i => $c) $rows[] = row($c, 10, '2026-10-0' . ($i + 1));
$rows[] = row('OFJI', 9, '2026-09-03');
$rows[] = row('OBIC', 10, '2026-10-20');
$sum = run($rows, filt([10])); $s = $sum['counts'];
same([$s['tc_target'], $s['tc_visited'], $s['tc_remaining'], $s['tc_noschedule'], $s['tc_coverage']], [6, 6, 0, 0, 100.0], 'g2 coverage');
same([$s['tc_team_visits'], $s['tc_repeat_visits']], [7, 1], 'g2 frequency');
same(isset($sum['groups']['OCAMPOS|OFJI|2026|M10']), false, 'g2 unscheduled branch is not a target');
$rows[] = row('OFJI', 10, null, null, 1);
same(run($rows, filt([10]))['counts']['tc_target'], 6, 'g2 closed branch leaves target');
$t = $rows; $t[] = row('OGAL', 10, '2026-11-02');            // date outside its scheduled month
same(run($t, filt([10]))['counts']['tc_period_conflicts'], 1, 'g2 conflict disclosed');
same(run($rows, filt([10]))['counts']['tc_out_of_target'], 0, 'g2 no stray evidence');
$sum = acal_tc_summary(acal_kpi_rows($rows, filt([10])), '2026-11-05', ['available' => false, 'reason' => 'x']);
same([$sum['counts']['tc_target'], $sum['counts']['tc_coverage'], $sum['counts']['tc_team_visits']], [null, null, null], 'g2 unavailable never 0');

// Group 3: SW counts per quarter; Oct + Nov revisit = one covered obligation x2; Q1 is a separate obligation; weighted totals; zero target.
$rows = [row('JOSE', 1, '2026-01-10'), row('JOSE', 10, '2026-10-05'), row('JOSE', 11, '2026-11-02')];
$sum = run($rows, filt()); $s = $sum['counts'];
same([$s['tc_target'], $s['tc_visited'], $s['tc_coverage']], [2, 2, 100.0], 'g3 weighted totals (V2.1038 scheduled-only: Q2, Q3 have no row so they are not targets)');
same([$sum['groups']['SW|JOSE|2026|Q4']['visit_count'], $s['tc_repeat_visits']], [2, 1], 'g3 Q4 x2');
$s = run($rows, filt([10]))['counts'];
same([$s['tc_target'], $s['tc_visited']], [1, 1], 'g3 month pick keeps the whole quarter');
$s = run([row('OGAL', 10, '2026-10-01')], filt([1]))['counts'];
same([$s['tc_target'], $s['tc_coverage']], [0, null], 'g3 zero target is N/A, not 100%');
$legacy = acal_tc_summary([row('OGAL', 10, '2026-10-01')], '2026-11-05')['counts'];
same([$legacy['tc_target'], $legacy['tc_coverage']], [null, null], 'g3 no roster = Unavailable');
echo "PASS coverage/repeat visits: $n assertions; no DB or browser used.\n";
