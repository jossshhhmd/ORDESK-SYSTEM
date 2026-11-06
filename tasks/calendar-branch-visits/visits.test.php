<?php
namespace VisitReadTest {
    function aper_query($conn, $sql, $values = []) {
        $GLOBALS['visit_reads'][] = [$sql, $values];
        return $GLOBALS['visit_source_fixture'];
    }
}
namespace {
require_once dirname(__DIR__, 2) . '/helpers/audit_calendar.php';
$checks = 0;
function visitSame($actual, $expected, $label) {
    global $checks;
    $checks++;
    if ($actual !== $expected) throw new RuntimeException($label . ': ' . json_encode([$actual, $expected]));
}
function visitRow($id, $date, $extra = []) {
    return $extra + ['id' => $id, 'branch_code' => 'ANGO', 'inventory_date' => $date, 'inventory_end_date' => null, 'own_physical' => 1, 'unlinked_physical' => 0, 'branch_status' => 'ACTIVE'];
}
$g = ['code' => 'ANGO', 'group' => 'SW', 'year' => 2026, 'period' => 'Q4', 'rows' => []];
$today = '2026-11-06';
$rows = [visitRow(1, '2026-10-02', ['inventory_end_date' => '2026-10-04']), visitRow(2, '2026-10-02', ['company' => 'Another company']), visitRow(3, '2026-11-04', ['schedule_year' => 2040, 'month_no' => 1])];
$baseline = acal_tc_summary([], $today);
$v = acal_recorded_visits(array_merge($rows, [$rows[2]]), $g, 71, $today);
visitSame($v['total'], 2, 'group 1: distinct visits, not records or days');
visitSame($v['visits'][1]['ids'], [1, 2], 'all same-day source ids, no duplicates');
visitSame($v['visits'][1]['end'], '2026-10-04', 'continuous range preserved');
visitSame($v['last'], '2026-11-04', 'last visit uses start date');
visitSame($v['secondary'], [['label' => 'November 2026', 'total' => 1]], 'current month context');
visitSame(acal_tc_summary([], $today), $baseline, 'personal counts do not mutate coverage');

$excluded = [visitRow(4, '2026-11-08'), visitRow(5, '2026-11-05', ['inventory_end_date' => $today]), visitRow(6, '2026-02-30'), visitRow(7, '2026-11-05', ['inventory_end_date' => '2026-11-04']), visitRow(8, null), visitRow(9, '2026-11-03', ['branch_status' => 'CL']), visitRow(10, '2026-09-30', ['inventory_end_date' => '2026-10-03']), visitRow(11, '2027-01-01'), visitRow(12, '2026-11-01', ['branch_code' => 'OTHER'])];
visitSame(acal_recorded_visits(array_merge($rows, $excluded), $g, 71, $today)['total'], 2, 'group 2: invalid, inactive, future, ongoing and other periods excluded');
$monthly = array_replace($g, ['group' => 'OCAMPOS', 'period' => 'M11']);
$m = acal_recorded_visits($rows, $monthly, 71, $today);
visitSame([$m['total'], $m['label'], $m['secondary'][0]['total']], [1, 'November 2026', 2], 'monthly primary, whole-quarter secondary across companies/import labels');
visitSame(count($m['visits']), 1, 'monthly disclosure uses primary period only');
$yearEnd = acal_recorded_visits(array_merge($rows, [visitRow(13, '2026-12-31', ['inventory_end_date' => '2027-01-02'])]), $g, 71, '2027-02-01');
visitSame([$yearEnd['total'], $yearEnd['last']], [3, '2026-12-31'], 'cross-year range allocated to start quarter');
visitSame(array_column($yearEnd['secondary'], 'label'), ['October 2026', 'November 2026', 'December 2026'], 'historical quarter has explicit three-month breakdown');
$zero = acal_recorded_visits([], $g, 71, $today);
visitSame([$zero['total'], $zero['last'], $zero['visits']], [0, null, []], 'complete zero is not unavailable');
visitSame(acal_recorded_visits($rows, array_replace($g, ['period' => 'Q9']), 71, $today)['total'], null, 'invalid server period fails closed');

$notMine = [visitRow(14, '2026-11-02', ['own_physical' => 0]), visitRow(15, '2026-11-03', ['own_physical' => 0, 'reporting_by' => 'Me'])];
visitSame(acal_recorded_visits(array_merge($rows, $notMine), $g, 71, $today)['total'], 2, 'group 3: other staff and reporting-only excluded');
visitSame(acal_recorded_visits($rows, $g, 0, $today)['total'], null, 'unresolved personal identity not zero');
visitSame(acal_recorded_visits(null, $g, 71, $today, 'Visit data unavailable')['reason'], 'Visit data unavailable', 'read failure stays unavailable');
$ambiguous = array_merge($rows, [visitRow(16, '2026-10-15', ['own_physical' => 0, 'unlinked_physical' => 1])]);
$partial = acal_recorded_visits($ambiguous, $monthly, 71, $today);
visitSame([$partial['total'], $partial['secondary'][0]['total']], [1, null], 'ambiguity affects its period, not an unrelated month');
$unknown = acal_recorded_visits($ambiguous, $g, 71, $today);
visitSame([$unknown['total'], $unknown['visits'], $unknown['secondary'][0]['total']], [null, [], 1], 'unknown quarter suppresses incomplete disclosure and retains known month');
$currentUnknown = acal_recorded_visits([visitRow(17, '2026-11-01', ['own_physical' => 0, 'unlinked_physical' => 1])], $g, 71, $today);
visitSame($currentUnknown['secondary'], [['label' => 'November 2026', 'total' => null]], 'ambiguous current month remains selected');
$alias = array_replace($g, ['code' => 'SWASIA']);
visitSame(acal_recorded_visits([visitRow(18, '2026-11-01', ['branch_code' => ' sw asian '])], $alias, 71, $today)['total'], 1, 'existing branch aliases normalize');

// Execute the actual prepared-read function with a namespaced query stub, without a DB.
$ref = new ReflectionFunction('acal_recorded_visit_source');
$lines = file($ref->getFileName());
eval('namespace VisitReadTest; ' . implode('', array_slice($lines, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1)));
$GLOBALS['visit_reads'] = [];
$GLOBALS['visit_source_fixture'] = $rows;
visitSame(\VisitReadTest\acal_recorded_visit_source(null, [$g, $monthly, $alias], 71), $rows, 'prepared reader returns candidate rows once');
visitSame(count($GLOBALS['visit_reads']), 1, 'one source query for multiple cards');
[$sql, $values] = $GLOBALS['visit_reads'][0];
visitSame($values[0], 71, 'query binds verified effective employee, never admin actor/filter');
visitSame(substr_count($sql, '?'), count($values), 'every parameter bound');
visitSame(str_contains($sql, "a.kind='physical' AND a.employee_id=?"), true, 'own physical assignment uses EXISTS');
visitSame(str_contains($sql, 'NOT EXISTS') && str_contains($sql, 'unlinked_physical'), true, 'bounded legacy ambiguity evidence');
foreach (['SW ASIA', 'SW-ASIA', 'SW ASIAN', '2026-10-01', '2027-01-01'] as $value) visitSame(in_array($value, $values, true), true, 'normalized alias/date bound ' . $value);
foreach (['schedule_year', 'i.company', 'i.status', 'reporting', 'LIMIT', 'UPDATE', 'DELETE', 'daily_'] as $term) visitSame(str_contains($sql, $term), false, 'no personal source narrowing/write: ' . $term);
\VisitReadTest\acal_recorded_visit_source(null, [$g], 0);
visitSame(count($GLOBALS['visit_reads']), 1, 'no source query for unresolved identity');
$page = file_get_contents(dirname(__DIR__, 2) . '/audit_calendar.php');
visitSame(substr_count($page, '$tcVisitIdentity = af_identity($conn);'), 1, 'existing identity resolver called once');
visitSame(str_contains($page, "\$tcPersonal = \$workspace === 'records';"), true, 'personal block remains Records only');
visitSame(str_contains($page, 'acal_recorded_visit_source($conn, $tcPage[\'groups\'], $tcVisitEmployee)'), true, 'source based on visible groups, not status-filtered source members');
echo "PASS 3 visit scenario groups: $checks assertions; synthetic/no DB/browser.\n";
}
