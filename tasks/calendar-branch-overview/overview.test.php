<?php
// V2.795 Branch Overview: pure aggregation checks, no session or DB.
function acal_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
require_once __DIR__ . '/../../helpers/audit_calendar.php';
function check($ok, $label) { if (!$ok) throw new Exception('FAIL: ' . $label); }
function period($code, $group, $year, $p, array $dates, $extra = []) {
    $vd = []; foreach ($dates as $d) $vd[$d] = [1];
    return $extra + ['code' => $code, 'group' => $group, 'year' => $year, 'period' => $p, 'month' => $group === 'SW' ? ((int)substr($p, 1) - 1) * 3 + 1 : (int)substr($p, 1),
        'company' => $code . ' Co', 'area' => 'North', 'visited' => (bool)$dates, 'planned' => false, 'submitted' => (bool)$dates, 'closed' => (bool)$dates, 'closed_late' => false,
        'visit_dates' => $vd, 'visit_count' => count($dates), 'rows' => []];
}
function summary(array $groups, $target = null) { return ['groups' => $groups, 'counts' => ['tc_target' => $target ?? count($groups), 'tc_coverage_reason' => 'Target roster not loaded']]; }

// 1. Unique counts: repeat visits never add to Visited, team visits are separate.
$g = [];
foreach (['A', 'B', 'C', 'D', 'E'] as $i => $c) $g[] = period("OB$c", 'OCAMPOS', 2026, 'M10', ['2026-10-0' . ($i + 1)]);
$g[] = period('OBIC', 'OCAMPOS', 2026, 'M9', ['2026-09-02']);
$g[] = period('OBIC', 'OCAMPOS', 2026, 'M10', ['2026-10-14']);
$g[] = period('SWAY', 'SW', 2026, 'Q4', ['2026-10-20']);
$g[] = period('SWZZ', 'SW', 2026, 'Q4', []);
$o = acal_branch_overview(summary($g), '', '', '', 1);
check($o['available'], 'available');
check($o['total'] === 8 && $o['visited'] === 7 && $o['remaining'] === 1 && $o['repeat'] === 1 && $o['team_visits'] === 8, 'unique counts 8/7/1/1/8');
check($o['pct'] === 87.5, 'pct visited/total');
$o = acal_branch_overview(summary(array_slice($g, 0, 8)), '', '', '', 1);
check($o['total'] === 7 && $o['visited'] === 7 && $o['pct'] === 100.0 && $o['team_visits'] === 8 && $o['repeat'] === 1, '7/7 with revisit');
$o = acal_branch_overview(summary(array_merge(array_slice($g, 0, 6), [$g[6], period('OBZZ', 'OCAMPOS', 2026, 'M10', [])])), '', '', '', 1);
check($o['total'] === 7 && $o['visited'] === 6 && $o['pct'] === 85.71 && $o['repeat'] === 1, '6 of 7 = 85.71 despite revisit');

// Same date twice (two auditors) is one visit.
$dup = period('OBIC', 'OCAMPOS', 2026, 'M10', ['2026-10-14']); $dup['visit_dates']['2026-10-14'] = [1, 2];
$o = acal_branch_overview(summary([$dup]), '', '', '', 1);
check($o['team_visits'] === 1 && $o['repeat'] === 0 && $o['rows'][0]['visits'] === 1, 'same-date duplicates once');
// The same date seen in two periods stays one visit.
$o = acal_branch_overview(summary([period('SWAY', 'SW', 2026, 'Q4', ['2026-10-20']), period('SWAY', 'SW', 2026, 'Q3', ['2026-10-20'])]), '', '', '', 1);
check($o['rows'][0]['visits'] === 1 && $o['rows'][0]['latest'] === '2026-10-20', 'cross-period same date');
// Progress denominators come from the selected scope.
$o = acal_branch_overview(summary([period('OBIC', 'OCAMPOS', 2026, 'M9', ['2026-09-02']), period('OBIC', 'OCAMPOS', 2026, 'M10', []), period('OBIC', 'OCAMPOS', 2026, 'M11', [])]), '', '', '', 1);
$r = $o['rows'][0];
check($r['obligations'] === 3 && $r['done'] === 1 && $r['submitted'] === 1 && $r['closed'] === 1 && count($r['periods']) === 3, 'scope-based progress');
check($r['periods'][0]['period'] === 'M11', 'history newest first');

// Group filter changes totals; category and search only narrow rows.
$o = acal_branch_overview(summary($g), 'SW', '', '', 1);
check($o['total'] === 2 && $o['visited'] === 1, 'SW only');
$o = acal_branch_overview(summary($g), '', 'remaining', '', 1);
check($o['total'] === 8 && $o['count'] === 1 && $o['rows'][0]['code'] === 'SWZZ', 'category narrows rows only');
$o = acal_branch_overview(summary($g), '', 'repeat', '', 1);
check($o['count'] === 1 && $o['rows'][0]['code'] === 'OBIC', 'repeat category');
$o = acal_branch_overview(summary($g), '', '', 'swa', 1);
check($o['count'] === 1 && $o['total'] === 8, 'search narrows rows only');
$o = acal_branch_overview(summary($g), '', '', 'zzz-none', 1);
check($o['count'] === 0 && $o['pages'] === 1, 'search no match');

// 20 per page, stable code order, page clamped.
$many = []; for ($i = 0; $i < 45; $i++) $many[] = period(sprintf('OB%03d', 45 - $i), 'OCAMPOS', 2026, 'M10', []);
$o = acal_branch_overview(summary($many), '', '', '', 3);
check($o['pages'] === 3 && $o['page'] === 3 && count($o['rows']) === 5 && $o['rows'][0]['code'] === 'OB041', 'page 3 of 45');
$o = acal_branch_overview(summary($many), '', '', '', 99);
check($o['page'] === 3, 'page clamp');
$o = acal_branch_overview(summary($many), '', '', '', 'x');
check($o['page'] === 1 && $o['rows'][0]['code'] === 'OB001', 'bad page');

// Zero targets is not Unavailable.
$o = acal_branch_overview(['groups' => [], 'counts' => ['tc_target' => 0, 'tc_coverage_reason' => '']], '', '', '', 1);
check($o['available'] && $o['total'] === 0 && $o['pct'] === null, 'zero targets');
$o = acal_branch_overview(['groups' => [], 'counts' => ['tc_target' => null, 'tc_coverage_reason' => 'No imported schedule found for the selected year']], '', '', '', 1);
check(!$o['available'] && $o['reason'] === 'No imported schedule found for the selected year', 'unavailable keeps reason');

// A code seen in two groups is disclosed, not merged silently.
$o = acal_branch_overview(summary([period('OBIC', 'OCAMPOS', 2026, 'M10', []), period('OBIC', 'SW', 2026, 'Q4', [])]), '', '', '', 1);
check($o['rows'][0]['conflict'] === true && $o['conflicts'] === 1, 'group conflict disclosed');

echo "PASS Branch Overview aggregation: unique counts, dedupe, scope progress, filters, paging, empty/unavailable, conflict.\n";
