<?php
// Retail Dashboard redesign V2.912 (PLAN T6/T9). Static source checks, CLI only, no DB, no browser. Exit 1 on any FAIL.
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__, 2);
$fail = 0;
$ok = function (bool $cond, string $msg) use (&$fail) { echo ($cond ? 'PASS ' : 'FAIL ') . $msg . PHP_EOL; if (!$cond) $fail++; };
$src = function (string $f) use ($root) { return file_get_contents("$root/$f"); };
$pf = $src('permit_files.php'); $lease = $src('lease_of_contract.php'); $js = $src('assets/branch_records.js'); $css = $src('assets/branch_records.css');

// S1 lint (node --check); the php -l part runs from the batch command.
$node = trim((string)shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
if ($node === '') {
    $ok(false, 'S1 node --check assets/branch_records.js (node not installed, JS NOT verified)');
} else {
    exec('node --check ' . escapeshellarg("$root/assets/branch_records.js") . ' 2>&1', $out, $rc);
    $ok($rc === 0, 'S1 node --check assets/branch_records.js' . ($rc ? ': ' . implode(' ', $out) : ''));
}

// S2 markup
foreach (['permit_files.php' => $pf, 'lease_of_contract.php' => $lease] as $f => $s) {
    $ok(strpos($s, '<details class="br-card br-filters"') === false, "S2 $f no <details> filters card");
    $ok(strpos($s, '<summary>Filters') === false, "S2 $f no <summary>Filters");
    $ok(strpos($s, 'brBranchCount') === false && strpos($s, 'br-kpi-link') === false, "S2 $f no brBranchCount / br-kpi-link");
}
$ok(substr_count($pf, '<section class="br-card br-filters" aria-label="Filters">') === 1, 'S2 filters section once');
foreach (['brFilterBranch', 'brFilterArea', 'brFilterCompany', 'brFilterType', 'brFilterYear', 'brClearFilters'] as $id) {
    $ok(strpos($pf, "id=\"$id\"") !== false, "S2 id=$id present");
}
$ok(strpos($pf, 'id="brPermitToggle"') !== false && strpos($pf, 'aria-expanded="false"') !== false && strpos($pf, 'aria-controls="brPermitTables"') !== false, 'S2 permit toggle aria-expanded=false + aria-controls');
$ok(preg_match('/id="brPermitTables"\s+hidden/', $pf) === 1, 'S2 brPermitTables hidden');
$ok(strpos($pf, 'id="brContent"') !== false && strpos($pf, 'List of Permits') > strpos($pf, 'id="brContent"'), 'S2 List of Permits after brContent');
$ok(preg_match_all('/branch_records\.(?:css|js)\?v=2.918/', $pf) === 2, 'S2 permit_files branch_records ?v=2.918 twice');
$ok(preg_match_all('/branch_records\.(?:css|js)\?v=2.918/', $lease) === 1 && strpos($lease, '2.910') === false && strpos($lease, '2.911') === false, 'S2 lease ?v=2.918 once, no 2.910/2.911');

// S3 JS/CSS
$ok(strpos($js, 'br-summary-panel') === false && strpos($js, 'data-report-card="Summary"') === false, 'S3 no br-summary-panel / data-report-card="Summary"');
$ok(substr_count($js, 'data-report-card="Summary KPIs"') === 1, 'S3 data-report-card="Summary KPIs" once');
$ok(strpos($js, 'More totals') !== false && strpos($js, 'permit_files.php?mode=history') !== false, 'S3 More totals + history link in JS');
$i = strpos($js, 'function renderOverview'); $body = $i === false ? '' : substr($js, $i);
$prev = -1; $order = true;
foreach (['renewalReminderPanel', 'summaryTotalsChart(', 'uploadsCard()', 'heatmapHTML(', "graph('Total Required Documents'"] as $n) {
    $p = strpos($body, $n);
    if ($p === false || $p <= $prev) $order = false;
    $prev = (int)$p;
}
$ok($body !== '' && $order, 'S3 renderOverview order: reminder < summaryTotals < uploadsCard < heatmap < Total Required Documents');
$ok(preg_match('/#brPermitToggle.*aria-expanded/s', $js) === 1, 'S3 #brPermitToggle handler sets aria-expanded');
$ok(strpos($js, 'branch_records.css?v=2.918') !== false, 'S3 JS report links branch_records.css?v=2.916');
$ok(strpos($css, '.br-permit-tables[hidden]') !== false && strpos($css, '248px') === false && strpos($css, '.br-kpi-link') === false, 'S3 CSS [hidden] rule, no 248px, no .br-kpi-link');
$ok(preg_match('/head=\[\[\'Number of Branches\'[^;]*\]\];/', $js, $hm) === 1 && substr_count($hm[0], "],['") === 3, 'S3 Summary Totals head = exactly 4 tiles, Branches first');
$ok(substr_count($pf, 'id="brUpdated"') === 1 && strpos($js, "\$('#brUpdated').textContent='Live · last updated '") !== false, 'S3 #brUpdated in markup + set by JS');

// S4 T9 additions (V2.912)
$ok(substr_count($pf, 'role="tab"') === 4 && substr_count($pf, 'aria-controls="brPanel-') === 4 && substr_count($pf, 'role="tabpanel"') === 4, 'S4 permit_files 4 role=tab + 4 aria-controls=brPanel- + 4 role=tabpanel');
$ds = strpos($pf, 'id="brPanel-documents"'); $de = strpos($pf, 'id="brPanel-branches"'); $lp = strpos($pf, 'List of Permits');
$ok($ds !== false && $de !== false && $lp !== false && $lp > $ds && $lp < $de, 'S4 List of Permits inside brPanel-documents');
$ok(strpos($js, "\$('#brDocumentsMount').innerHTML='<section class=\"br-card br-documents-panel\" data-report-card=\"Documents\"") !== false, 'S4 br-documents-panel built inside Documents mount');
preg_match_all('/data-report-card="([^"\x27+]+)"/', $js, $cm); preg_match_all("/graph\\('([^']+)'/", $js, $gm);
$names = array_unique(array_merge($cm[1], $gm[1])); sort($names);
$want = ['Summary KPIs', 'Documents Uploaded', 'Documents', 'Total Required Documents', 'Permit Record Status', 'Document File Status', 'Total Branches']; sort($want);
$ok($names === $want, 'S4 data-report-card names exactly the 7 expected: ' . implode(', ', $names));
foreach (['ordesk-permit-bar-color', 'ordesk-permit-view', 'ordesk-permit-docs-uploaded', 'ordesk-permit-status-style'] as $k) $ok(strpos($js, $k) !== false, "S4 localStorage key $k present");
$ok(preg_match("/renewURL=r=>'permit_files\\.php\\?mode=history[^;]*&record='/", $js) === 1 && strpos($js, 'href="\'+esc(renewURL(r))+\'"') !== false, 'S4 Renew href uses renewURL with mode=history and record=');
$hs = strpos($js, 'function heatmapHTML'); $hn = $hs === false ? false : strpos($js, "\n function ", $hs + 5);
$ok($hs !== false && strpos(substr($js, $hs, $hn === false ? null : $hn - $hs), 'visibleTemplates()') !== false, 'S4 heatmap columns from visibleTemplates()');
foreach (['Export table', 'sparkline', 'saved for all dashboards'] as $bad) $ok(strpos($js . $pf . $lease, $bad) === false, "S4 no '$bad' in JS/PHP");
$ok(preg_match('/\bTarget\b/', $js . $pf . $lease) === 0, 'S4 no word "Target" in JS/PHP');
$ok(strpos($js, 'data-br-kpi="\'+kpis[i]') !== false && strpos($js, 'br-headline" data-br-point') === false && strpos($js, 'data-br-point="\'+esc(label)+\'" data-br-value') !== false, 'S4 headline tiles use data-br-kpi, not data-br-point');
$ok(strpos($lease, 'branch_records.css?v=2.918') !== false, 'S4 lease_of_contract loads branch_records.css?v=2.916');

exit($fail ? 1 : 0);
