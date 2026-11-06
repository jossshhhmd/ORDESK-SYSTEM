from pathlib import Path
R=Path(r'C:\xampp\htdocs\monitoring_system')
def edit(name,fn):
 p=R/name;b=p.read_bytes();s=b.decode();out=fn(s.replace('\r\n','\n'));p.write_bytes(out.replace('\n','\r\n' if b'\r\n' in b else '\n').encode())
def helper(s):
 start=s.index("if (!function_exists('acal_kpis'))")
 end=s.index("if (!function_exists('acal_area_coverage'))",start)
 old=s[start:end]
 a=old.index('        $tcBranches = [];');b=old.index('        foreach ($rows as $r) {',a)
 aggregation=old[a:b].replace('$k +=', '$k =').replace('$tcRows ?? $rows','$rows')
 aggregation=aggregation.replace('            $tcBranches[$key] = $o;', "            $o['code'] = abc_normalize_branch_code($code);\n            $o['group'] = $group;\n            $o['year'] = (int) ($r['schedule_year'] ?? 0);\n            $o['period'] = $period;\n            $o['month'] = $group === 'SW' ? ($q - 1) * 3 + 1 : $m;\n            $o['rows'][] = $r;\n            $tcBranches[$key] = $o;")
 c=old.index('        foreach ($tcBranches as $branch) {',b);d=old.index('        return $k;',c)
 summary="if (!function_exists('acal_tc_summary')) {\n    function acal_tc_summary(array $rows, $today = null)\n    {\n"+aggregation+old[c:d]+"        return ['groups' => $tcBranches, 'counts' => $k];\n    }\n}\n\n"
 new=old[:a]+"        $summary = $tcSummary ?? acal_tc_summary($tcRows ?? $rows, $today);\n        $k += $summary['counts'];\n"+old[b:c]+old[d:]
 new=new.replace('$tcRows = null)', '$tcRows = null, $tcSummary = null)')
 paging='''if (!function_exists('acal_tc_detail_page')) {
    function acal_tc_detail_page(array $summary, $category, $page)
    {
        if (!is_string($category) || !in_array($category, ['visited', 'remaining', 'submitted', 'closed'], true)) return null;
        $groups = array_values(array_filter($summary['groups'], function ($g) use ($category) { return $category === 'remaining' ? !$g['visited'] : $g[$category]; }));
        usort($groups, function ($a, $b) { return ($b['year'] <=> $a['year']) ?: ($b['month'] <=> $a['month']) ?: strcmp($a['code'], $b['code']) ?: strcmp($a['group'], $b['group']); });
        $pages = max(1, (int) ceil(count($groups) / 20));
        $page = is_scalar($page) ? filter_var($page, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        $page = min($pages, $page ?: 1);
        return ['total' => count($groups), 'pages' => $pages, 'page' => $page, 'groups' => array_slice($groups, ($page - 1) * 20, 20)];
    }
}

'''
 return s[:start]+summary+paging+new+s[end:]
edit('helpers/audit_calendar.php',helper)
def page(s):
 s=s.replace('$kpis = acal_kpis($rows, null, acal_kpi_rows($allRows, $f));',"$tcSummary = acal_tc_summary(acal_kpi_rows($allRows, $f));\n    $kpis = acal_kpis($rows, null, null, $tcSummary);")
 start=s.index('<section class="kpis tc-branch-kpis"');end=s.index('</section>',start)+len('</section>')
 cards='''<!-- patch-v2.790-kpi-details -->
<?php
$tcLabels = ['visited' => 'Visited Branch', 'remaining' => 'Remaining Branch for visit', 'submitted' => 'Submitted Report (initial)', 'closed' => 'Final / Close Report'];
$tcNotes = ['visited' => 'Inventory day passed', 'remaining' => number_format($kpis['tc_planned']) . ' planned - ' . number_format($kpis['tc_noschedule']) . ' not yet scheduled', 'submitted' => 'Includes later closed reports', 'closed' => number_format($kpis['tc_closed_late']) . ' closed late'];
$tcKey = is_string($_GET['kpi'] ?? null) ? $_GET['kpi'] : '';
$tcPage = acal_tc_detail_page($tcSummary, $tcKey, $_GET['kpi_page'] ?? 1);
$tcQuery = $queryBase;
$tcQuery['workspace'] = $workspace;
foreach (['page', 'staff'] as $key) {
    $value = is_scalar($_GET[$key] ?? null) ? filter_var($_GET[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
    if ($value) $tcQuery[$key] = $value; else unset($tcQuery[$key]);
}
$tcQuery['sort'] = ($_GET['sort'] ?? '') === 'oldest' ? 'oldest' : 'latest';
if (isset($tcQuery['undated'])) $tcQuery['undated'] = $tcQuery['undated'] === '1' ? '1' : '0';
$tcUrl = function ($category, $page = 1) use ($tcQuery) {
    $q = $tcQuery;
    if ($category !== '') { $q['kpi'] = $category; $q['kpi_page'] = $page; }
    return 'audit_calendar.php?' . http_build_query($q);
};
?>
<section class="kpis tc-branch-kpis" aria-label="Summary">
<?php foreach ($tcLabels as $key => $label): ?>
<a id="acalKpi-<?php echo $key; ?>" class="kpi <?php echo $key === 'remaining' ? 'amber' : ($key === 'submitted' ? 'violet' : 'green'); ?>" href="<?php echo acal_h($tcUrl($key)); ?>#acalKpiDetails" aria-controls="acalKpiDetails" aria-expanded="<?php echo $tcPage && $tcKey === $key ? 'true' : 'false'; ?>"><span class="tc-kpi-label"><?php echo acal_h($label); ?></span><strong><?php echo number_format($kpis['tc_' . $key]); ?></strong><span><?php echo acal_h($tcNotes[$key]); ?></span></a>
<?php endforeach; ?>
</section>'''
 s=s[:start]+cards+s[end:]
 pos=s.index('<?php endif; ?>\n\n<div id="acalDashboardContent"')
 panel='''<?php if ($tcPage):
    $tcRowsShown = [];
    foreach ($tcPage['groups'] as $g) foreach ($g['rows'] as $r) $tcRowsShown[] = $r;
    $tcNames = [];
    if ($tcRowsShown) foreach (acal_calendar_payload($conn, $tcRowsShown, [], $f['year'], $canManage, $dueDays, date('Y-m-d'))['rows'] as $r) $tcNames[$r['id']] = $r;
?>
<section id="acalKpiDetails" class="panel tc-details" aria-labelledby="acalKpiHeading">
<div class="tc-details-head"><div><h2 id="acalKpiHeading" tabindex="-1"><?php echo acal_h($tcLabels[$tcKey]); ?></h2><p><?php echo number_format($tcPage['total']); ?> branch-periods · <?php echo acal_h($scopeLabel); ?> · Current card filters</p></div><a class="btn btn-light" href="<?php echo acal_h($tcUrl('')); ?>#acalKpi-<?php echo $tcKey; ?>">Close</a></div>
<?php if (!$tcPage['total']): ?><p>No branch-periods match this card and the current filters.</p><?php endif; ?>
<?php foreach ($tcPage['groups'] as $g): ?>
<article class="tc-detail-item"><h3><?php echo acal_h($g['code'] . ' · ' . $g['group'] . ' · ' . $g['year'] . ' ' . $g['period']); ?></h3>
<p><?php echo acal_h(implode(' · ', array_unique(array_column($g['rows'], 'company')))); ?> · <?php echo acal_h(implode(', ', array_unique(array_column($g['rows'], 'area')))); ?></p>
<p><?php echo $g['visited'] ? 'Visited' : ($g['planned'] ? 'Planned visit' : 'Not yet scheduled'); ?> · <?php echo $g['submitted'] ? 'Initial report submitted' : 'Initial report not submitted'; ?> · <?php echo $g['closed'] ? 'Final report closed' : 'Final report open'; ?><?php if ($g['closed_late']): ?> · Closed late<?php endif; ?></p>
<details><summary><?php echo count($g['rows']); ?> inventory record(s) — dates, staff and reports</summary>
<?php foreach ($g['rows'] as $r): $names = $tcNames[$r['id']] ?? []; ?>
<dl class="tc-source"><dt>Record / Company / Area</dt><dd><?php echo acal_h($r['id'] . ' · ' . $r['company'] . ' · ' . $r['area']); ?></dd>
<dt>Inventory</dt><dd><?php echo acal_h($r['inventory_date'] ? $r['inventory_date'] . (!empty($r['inventory_end_date']) && $r['inventory_end_date'] !== $r['inventory_date'] ? ' to ' . $r['inventory_end_date'] : '') : ($r['inventory_text'] ?: 'Not yet scheduled')); ?></dd>
<dt>Physical staff</dt><dd><?php echo acal_h(implode(', ', $names['pn'] ?? []) ?: '—'); ?></dd><dt>Reporting staff</dt><dd><?php echo acal_h(implode(', ', $names['rn'] ?? []) ?: '—'); ?></dd>
<dt>Initial submitted</dt><dd><?php echo acal_h($r['report_submitted_at'] ?: 'Not submitted'); ?></dd><dt>Final closed</dt><dd><?php echo acal_h(($r['closed_report_date'] ?: 'Not closed') . (!empty($r['closed_late']) ? ' · Closed late' : '')); ?></dd></dl>
<?php endforeach; ?></details></article>
<?php endforeach; ?>
<nav class="tc-details-head" aria-label="KPI detail pages"><span>Page <?php echo $tcPage['page']; ?> of <?php echo $tcPage['pages']; ?> · 20 branch-periods per page</span><div>
<?php if ($tcPage['page'] > 1): ?><a class="btn btn-light" href="<?php echo acal_h($tcUrl($tcKey, $tcPage['page'] - 1)); ?>#acalKpiDetails">Previous</a><?php endif; ?>
<?php if ($tcPage['page'] < $tcPage['pages']): ?><a class="btn btn-light" href="<?php echo acal_h($tcUrl($tcKey, $tcPage['page'] + 1)); ?>#acalKpiDetails">Next</a><?php endif; ?></div></nav>
</section>
<?php endif; ?>
'''
 s=s[:pos]+panel+s[pos:]
 return s.replace('audit_calendar.css?v=2.786','audit_calendar.css?v=2.790').replace('audit_calendar.js?v=2.785','audit_calendar.js?v=2.790')
edit('audit_calendar.php',page)
edit('assets/audit_calendar.js',lambda s:s.replace("    const fields =", "    // Restore focus only for the KPI navigation targets.\n    if (location.hash === '#acalKpiDetails') document.getElementById('acalKpiHeading')?.focus();\n    else if (/^#acalKpi-(visited|remaining|submitted|closed)$/.test(location.hash)) document.getElementById(location.hash.slice(1))?.focus();\n\n    const fields =",1))
edit('assets/audit_calendar.css',lambda s:s+'''\n/* V2.790: read-only KPI detail navigation. */
.mk .tc-branch-kpis a.kpi{text-decoration:none;color:inherit}
.mk .tc-branch-kpis .tc-kpi-label{font-size:9px;font-weight:900;text-transform:uppercase}
.mk .tc-branch-kpis a.kpi:hover,.mk .tc-branch-kpis a[aria-expanded="true"]{border-color:#2459c5;box-shadow:0 0 0 2px #2459c522}
.mk .tc-branch-kpis a:focus-visible,.mk .tc-details a:focus-visible,.mk .tc-details summary:focus-visible{outline:3px solid #2459c5;outline-offset:3px}
.mk .tc-details{padding:20px;margin:16px 0;overflow-wrap:anywhere;scroll-margin-top:70px}
.mk .tc-details-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.mk .tc-detail-item{border-top:1px solid #dce5f4;padding:16px 0}
.mk .tc-detail-item h3{margin:0;color:#164894}.mk .tc-detail-item p{margin:7px 0}
.mk .tc-details summary{cursor:pointer;padding:12px 0;color:#164894;font-weight:700}
.mk .tc-source{display:grid;grid-template-columns:160px minmax(0,1fr);gap:8px 14px;background:#f5f8ff;padding:14px;border-radius:10px}
.mk .tc-source dt{font-weight:700}.mk .tc-source dd{margin:0;min-width:0}
@media(max-width:600px){.mk .tc-source{grid-template-columns:minmax(0,1fr);gap:4px}.mk .tc-source dd{margin-bottom:10px}.mk .tc-details{padding:14px}}
''')
