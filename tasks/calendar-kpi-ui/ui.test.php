<?php
// Render only the existing read-only panel, without bootstrapping sessions or a DB.
function acal_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
require_once __DIR__ . '/../../helpers/audit_calendar.php';
$source = file_get_contents(__DIR__ . '/../../audit_calendar.php');
$start = strpos($source, '<!-- patch-v2.791-kpi-ui -->');
$template = substr($source, $start, strpos($source, '</section>', $start) + 10 - $start);
function renderPanel($key, $groups, $page = 1, $total = 1, $visitRows = null, $employeeId = 0, $personal = false) {
    global $template;
    $tcKey = $key; $tcLabels = [$key => 'Branch <overview>']; $scopeLabel = 'All years';
    $tcPage = ['groups' => $groups, 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / 20))];
    $tcNames = [1 => ['pn' => ['<script>staff</script>'], 'rn' => ['R & D']]];
    $tcPersonal = $personal; $tcVisitRows = $visitRows; $tcVisitEmployee = $employeeId;
    $tcVisitToday = '2026-11-06'; $tcVisitReason = 'Personal account link required';
    $tcUrl = fn($k, $p = 1) => '?kpi=' . $k . '&kpi_page=' . $p;
    ob_start(); eval('?>' . $template); return ob_get_clean();
}
function check($ok, $label) { if (!$ok) throw new Exception($label); }
$row = ['id'=>1, 'company'=>'Company <test>', 'area'=>'M&M', 'inventory_date'=>'2026-10-01', 'inventory_end_date'=>'2026-10-03', 'inventory_text'=>'', 'report_submitted_at'=>'', 'closed_report_date'=>'', 'closed_late'=>0];
$g = ['code'=>'<script>branch</script>', 'group'=>'SW', 'year'=>2026, 'period'=>'Q4', 'visited'=>true, 'planned'=>true, 'submitted'=>false, 'closed'=>true, 'closed_late'=>true, 'rows'=>[$row, $row]];
$html = renderPanel('visited', [$g], 2, 25, [$row + ['branch_code'=>$g['code'], 'own_physical'=>1]], 71, true);
check(!str_contains($html, '<script>'), 'escape dynamic data');
check(str_contains($html, '&lt;script&gt;staff') && str_contains($html, '&lt;script&gt;branch'), 'retain escaped branch/staff');
check(substr_count($html, '<dl class="tc-source">') === 2, 'retain every nested inventory row');
check(str_contains($html, 'Closed late') && str_contains($html, 'Not submitted'), 'report statuses');
check(str_contains($html, 'Recorded visits') && str_contains($html, 'View visit dates (1)') && str_contains($html, 'Last recorded visit:'), 'personal count and inspectable last date');
check(str_contains($html, 'not attendance confirmation') && str_contains($html, 'datetime="2026-10-01"'), 'honest source and semantic date');
check(str_contains($html, 'Showing 21–25 of 25') && str_contains($html, '>Previous</a>') && !str_contains($html, '>Next</a>'), 'last-page ranges/navigation');
$g['visited']=false; $g['closed']=false; $g['closed_late']=false; $g['submitted']=true;
$html = renderPanel('remaining', [$g], 1, 25, [], 71, true);
check(str_contains($html, 'Planned visit') && str_contains($html, '>Submitted</span>') && str_contains($html, '>Open</span>'), 'planned/submitted/open labels');
check(str_contains($html, '>Next</a>') && !str_contains($html, '>Previous</a>'), 'first-page navigation');
check(str_contains($html, 'No recorded visit') && !str_contains($html, '<details class="tc-visits">'), 'zero count without empty date expander');
$unavailable = renderPanel('remaining', [$g], 1, 25, null, 0, true);
check(str_contains($unavailable, '>Unavailable</strong>') && str_contains($unavailable, 'Personal account link required') && !str_contains($unavailable, 'No recorded visit'), 'unavailable distinct from zero');
$otherWorkspace = renderPanel('remaining', [$g], 1, 25);
check(!str_contains($otherWorkspace, 'Recorded visits') && !str_contains($otherWorkspace, 'tc-visit-scope'), 'other workspace presentation unchanged');
$html = renderPanel('closed', [], 1, 0);
check(str_contains($html, 'No branch-periods match') && !str_contains($html, 'Expand page'), 'empty fallback');
echo "PASS 3 panel-render scenarios: escaping, source records, status, paging, empty state.\n";
