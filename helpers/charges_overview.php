<?php
/** Presentation over the existing canonical, identically filtered aggregates. */
function cov_rows($current, $previous, $key, $categoryLabels = false) {
    $old = [];
    foreach ($previous as $row) $old[(string)$row[$key]] = $row;
    $rows = [];
    foreach ($current as $row) {
        $label = (string)$row[$key];
        $prior = $old[$label] ?? ['total'=>0,'records'=>0];
        $rows[] = ['label'=>$categoryLabels ? acm_category_label($label) : $label,
            'amount'=>(float)$row['total'], 'records'=>intval($row['records']),
            'previous_amount'=>(float)$prior['total'], 'previous_records'=>intval($prior['records'])];
        unset($old[$label]);
    }
    foreach ($old as $label=>$prior) $rows[] = ['label'=>$categoryLabels ? acm_category_label($label) : $label,
        'amount'=>0,'records'=>0,'previous_amount'=>(float)$prior['total'],'previous_records'=>intval($prior['records'])];
    return $rows;
}

function cov_chart($rows, $currentLabel, $previousLabel, $compare, $id, $limit = 0, $series = []) {
    global $covGraphChoices;
    $payload = ['graphChoices'=>$covGraphChoices[$id] ?? null, 'rows'=>$rows,'current'=>$currentLabel,'previous'=>$previousLabel,'compare'=>$compare,'limit'=>$limit,'series'=>$series];
    echo '<div class="cov-chart" data-cov-chart="' . cdv_payload($payload) . '" data-cov-id="' . acm_h($id) . '">';
    echo '<div class="cov-legend">';
    if ($series) {
        foreach ($series as $year) echo '<span title="'.acm_h($year['scope']).'">'.acm_h($year['label']).'</span>';
    } else {
        echo '<span>'.acm_h($currentLabel).'</span>';
        if ($compare) echo '<span class="cov-prior">'.acm_h($previousLabel).'</span>';
    }
    echo '</div><div data-cov-rows></div><noscript>Enable JavaScript to view the period chart.</noscript></div>';
}

function cov_panel($title, $rows, $currentLabel, $previousLabel, $compare, $id, $url, $limit = 0, $chart = 'horizontal', $subtitle = '', $links = [], $series = []) {
    $types = in_array($chart, ['bar', 'line'], true)
        ? ['bar'=>'Bar', 'line'=>'Line', 'table'=>'Table']
        : ($chart === 'gauge' ? ['gauge'=>'Semi-donut', 'horizontal'=>'Bar', 'line'=>'Line', 'table'=>'Table'] : ['horizontal'=>'Bar', 'table'=>'Table']);
    if (in_array($id, ['companies','branches','areas','business-groups'], true)) $types = ['horizontal'=>'Bar', 'line'=>'Line', 'table'=>'Table'];
    if ($id === 'business-groups') $types = ['bar'=>'Bar', 'horizontal'=>'Horizontal Bar', 'line'=>'Line', 'table'=>'Table'];
    if ($id === 'companies') $types = ['bar'=>'Bar', 'horizontal'=>'Horizontal Bar', 'line'=>'Line', 'table'=>'Table'];
    if ($id === 'detail-summary') $types = ['bar'=>'Bar', 'line'=>'Line', 'table'=>'Table'];
    echo '<section class="panel overview-card cov-panel" data-charges-panel="overview-'.acm_h($id).'" data-cov-default="'.acm_h($chart).'">';
    echo '<div class="panel-head"><div><h2>'.acm_h($title).'</h2><div class="sub">'.acm_h($subtitle).'</div></div><div class="cov-head-actions">';
    echo '<details class="cov-options" data-cov-options-ui="shared"><summary aria-label="Graph Options for '.acm_h($title).'">Graph Options</summary><div class="cov-options-body">';
    echo '<label class="cov-type-label">Chart Type<select data-cov-type aria-label="Chart type for '.acm_h($title).'">';
    foreach ($types as $value=>$label) echo '<option value="'.$value.'"'.($value === $chart ? ' selected' : '').'>'.$label.'</option>';
    echo '</select></label>';
    // V2.617: 3D bars; Flat keeps the previous look. Only shown while Chart Type is Bar.
    echo '<label class="cov-type-label" data-cov-bar-style-host>Bar style<select data-cov-bar-style aria-label="Bar style for '.acm_h($title).'"><option value="extruded" selected>Extruded 3D</option><option value="deep">Deep block 3D</option><option value="floor">Floor grid 3D</option><option value="flat">Flat</option></select></label>';
    // V2.618: 3D semi-donut. Only shown while Chart Type is Semi-donut.
    echo '<label class="cov-type-label" data-cov-donut-style-host hidden>Donut style<select data-cov-donut-style aria-label="Donut style for '.acm_h($title).'"><option value="tilt" selected>Tilted 3D</option><option value="face">Face-on 3D</option><option value="deep">Deep block + floor 3D</option><option value="flat">Flat</option></select></label>';
    // Only Charges Trend exposes a dataset switch; other charts retain their dataset.
    $groups = ['period'=>['Period',['monthly'=>'Monthly','quarterly'=>'Quarterly']]];
    if (in_array($id, ['summary-total', 'summary-employee'], true)) {
        $groups['data'] = ['Trend Data',['total'=>'Total Charges','employee'=>'Employee Charges']];
    }
    foreach ($groups as $key=>$group) {
        echo '<div class="cov-option-links"><span>'.acm_h($group[0]).'</span><div class="cov-option-choices">';
        foreach ($group[1] as $value=>$label) echo '<button type="button" data-cov-'.$key.'="'.$value.'" aria-pressed="false">'.acm_h($label).'</button>';
        if ($key === 'period') echo '<div data-cov-period-picker></div>';
        echo '</div></div>';
    }
    cdv_controls();
    if (isset($types['line'])) {
        echo '<div class="cov-label-controls" data-cov-line-controls hidden><span>Value Labels</span><div role="group" aria-label="Line value labels">';
        foreach (['on'=>'ON','off'=>'OFF'] as $value=>$label) echo '<button type="button" data-cov-value-labels="'.$value.'" aria-pressed="'.($value === 'on' ? 'true' : 'false').'">'.$label.'</button>';
        echo '</div><small>Exact values stay in point tooltips. Crowded labels use free lanes.</small></div>';
    }
    echo '<button type="button" class="cov-reset" data-cov-reset>Reset graph</button></div></details>';
    echo '<a class="view-all" href="'.acm_h($url).'">View All →</a></div></div>';
    cov_chart($rows, $currentLabel, $previousLabel, $compare, $id, $limit, $series);
    echo '<p class="charges-basis">Amount share uses signed amount / sum of absolute amounts in this panel. Records share uses records / panel records. Both uses separate metric scales. Semi-donut fill shows magnitude; exact signed values remain visible.</p></section>';
}

function cov_matrix_preview($rows, $url, $quarters) {
    echo '<section class="panel cov-matrix-panel"><div class="panel-head"><div><h2>Audit Matrix Summary</h2><div class="sub">Top five branches / sections by quarter · same filtered data as Audit Matrix</div></div><a class="view-all" href="'.acm_h($url).'">View All →</a></div>';
    echo '<div class="responsive-table" tabindex="0" role="region" aria-label="Audit Matrix Summary"><table class="matrix"><thead><tr><th>Branch / Section</th>';
    foreach ($quarters as $quarter) echo '<th>Q'.(int)$quarter.'</th>';
    echo '<th>Total</th></tr></thead><tbody>';
    $max = 1;
    foreach ($rows as $row) foreach ($quarters as $quarter) $max = max($max, abs((float)$row['q'.$quarter]));
    foreach (array_slice($rows, 0, 5) as $row) {
        echo '<tr><td>'.acm_h($row['branch_section']).'</td>';
        foreach ($quarters as $quarter) {
            $value = (float)$row['q'.$quarter];
            $alpha = .04 + .16 * abs($value) / $max;
            $rgb = $value < 0 ? '198,80,84' : '47,98,199';
            echo '<td style="background:rgba('.$rgb.','.number_format($alpha, 4, '.', '').')">'.ad_money($value).'</td>';
        }
        echo '<td>'.ad_money($row['total']).'</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="'.(count($quarters) + 2).'" class="empty">No matrix activity matches the selected filters.</td></tr>';
    echo '</tbody></table></div></section>';
}

function cov_kpi($current, $previous, $available, $previousLabel) {
    echo '<small class="cov-kpi-comparison">';
    if (!$available) echo 'No comparison data';
    else {
        $difference = $current - $previous;
        $percent = abs($previous) > 0.000001 ? ' · ' . sprintf('%+.2f', $difference / abs($previous) * 100) . '%' : ' · % unavailable (zero base)';
        echo acm_h($previousLabel . ': ' . ad_money($previous)) . '<br>' . acm_h('Change ' . ($difference > 0 ? '+' : '') . ad_money($difference) . $percent);
    }
    echo '</small>';
}
