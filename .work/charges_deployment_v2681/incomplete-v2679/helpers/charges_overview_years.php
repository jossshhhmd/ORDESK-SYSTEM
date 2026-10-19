<?php
/** V2.543: Year projections over the already-authorised, filtered datasets. */
function cov_year_partition($rows, $years) {
    $groups = array_fill_keys($years, []);
    foreach ($rows as $row) {
        $year = intval($row['report_year'] ?? 0);
        if (isset($groups[$year])) $groups[$year][] = $row;
    }
    return $groups;
}

function cov_year_index($rows, $key) {
    $index = [];
    foreach ($rows as $row) $index[(string)$row[$key]] = $row;
    return $index;
}

function cov_year_data($years, $financialRows, $totalRows, $employeeRows, $analyticsRows, $filters) {
    $financial = cov_year_partition($financialRows, $years);
    $totals = cov_year_partition($totalRows, $years);
    $analytics = cov_year_partition($analyticsRows, $years);
    $result = [];
    foreach ($years as $year) {
        // Keep the canonical Employee source/monitoring fallback rules when
        // a non-Employee category filter is driving the Employee summary.
        $yearFilters = $filters;
        $yearFilters['year'] = [$year];
        $yearEmployees = ad_filter_employee_rows($employeeRows, $yearFilters, 'auto');
        $kpi = ada_kpi($totals[$year]);
        $categories = cov_year_index(ada_category_totals($financial[$year]), 'category');
        $employee = $categories['EMPLOYEE'] ?? ['records'=>0, 'total'=>0.0];
        $employeeAmount = ad_reconciled_display_amount($kpi['total_charges'], $employee['total'])['display'];
        $indicators = [
            'total'=>['amount'=>(float)$kpi['total_charges'], 'records'=>(int)$kpi['records']],
            'employee'=>['amount'=>(float)$employeeAmount, 'records'=>(int)$employee['records']],
        ];
        foreach (['lost'=>'LOST_PRODUCT', 'sr'=>'SR', 'account'=>'ACCOUNTABILITY', 'other'=>'OTHER_CHARGES'] as $id=>$category) {
            $row = $categories[$category] ?? ['records'=>0, 'total'=>0.0];
            $indicators[$id] = ['amount'=>(float)$row['total'], 'records'=>(int)$row['records']];
        }
        $month = ada_month_totals($totals[$year]);
        $quarter = ada_quarter_totals($totals[$year]);
        $result[$year] = [
            'kpis'=>$indicators,
            'categories'=>cov_year_index(ada_category_totals($analytics[$year]), 'category'),
            'branches'=>cov_year_index(ada_group_totals($analytics[$year], 'branch_section'), 'branch_section'),
            'business'=>cov_year_index(ada_group_totals($analytics[$year], 'business_group', 'Unspecified'), 'business_group'),
            'areas'=>cov_year_index(ada_group_totals($analytics[$year], 'area_ho', 'Unspecified'), 'area_ho'),
            'companies'=>cov_year_index(ada_group_totals($analytics[$year], 'company'), 'company'),
            'month'=>$month, 'quarter'=>$quarter,
            'employee_month'=>ad_reconcile_period_totals($month, ada_month_totals($yearEmployees)),
            'employee_quarter'=>ad_reconcile_period_totals($quarter, ada_quarter_totals($yearEmployees)),
            'matrix'=>cov_year_index(ada_matrix_rows($analytics[$year], 0), 'branch_section'),
        ];
    }
    return $result;
}

function cov_year_group_rows($combined, $data, $years, $group, $key, $categoryLabels = false) {
    $rows = [];
    foreach ($combined as $row) {
        $id = (string)$row[$key];
        $values = [];
        foreach ($years as $year) {
            $value = $data[$year][$group][$id] ?? ['total'=>0.0, 'records'=>0];
            $values[(string)$year] = ['amount'=>(float)$value['total'], 'records'=>(int)$value['records']];
        }
        $rows[] = ['label'=>$categoryLabels ? acm_category_label($id) : $id,
            'amount'=>(float)$row['total'], 'records'=>(int)$row['records'], 'years'=>$values];
    }
    return $rows;
}

function cov_year_period_rows($combined, $data, $years, $kind, $positions, $monthly) {
    $rows = [];
    foreach ($positions as $position) {
        $values = [];
        foreach ($years as $year) {
            $value = $data[$year][$kind][$position] ?? ['total'=>0.0, 'records'=>0];
            $values[(string)$year] = ['amount'=>(float)$value['total'], 'records'=>(int)$value['records']];
        }
        $row = $combined[$position] ?? ['total'=>0.0, 'records'=>0];
        $rows[] = ['label'=>$monthly ? strtoupper(substr(acm_month_name($position), 0, 3)) : 'Q'.$position,
            'amount'=>(float)$row['total'], 'records'=>(int)$row['records'], 'years'=>$values];
    }
    return $rows;
}
/* V2.635: the years can be shown in any order; the "vs" comparison always reads newest year first. */
function cov_year_pair($series) {
    $pair = array_values($series);
    usort($pair, function ($a, $b) { return intval($b['label']) <=> intval($a['label']); });
    return $pair;
}

function cov_year_kpi($data, $series, $key) {
    echo '<div class="cov-kpi-years">';
    foreach ($series as $year) {
        $value = $data[$year['id']]['kpis'][$key];
        echo '<div class="cov-kpi-year"><span>'.acm_h($year['label']).'</span><b class="cov-year-amount">'.ad_money($value['amount']).'</b>';
        echo '<small>'.ad_int($value['records']).' records</small></div>';
    }
    if (count($series) === 2) {
        $pair = cov_year_pair($series);
        $new = $data[$pair[0]['id']]['kpis'][$key]['amount'];
        $old = $data[$pair[1]['id']]['kpis'][$key]['amount'];
        $difference = $new - $old;
        $percent = abs($old) > 0.000001 ? sprintf('%+.2f', $difference / abs($old) * 100).'%' : '% unavailable (zero base)';
        echo '<div class="cov-kpi-change"><span>'.acm_h($pair[0]['label'].' vs '.$pair[1]['label']).'</span>';
        echo '<b class="cov-year-amount">'.acm_h(($difference > 0 ? '+' : '').ad_money($difference)).'</b><small>'.acm_h($percent).'</small></div>';
    }
    echo '</div>';
}

function cov_year_matrix_preview($rows, $url, $quarters, $data, $series) {
    echo '<section class="panel cov-matrix-panel"><div class="panel-head"><div><h2>Audit Matrix Summary</h2>';
    echo '<div class="sub">Top five branches / sections · selected years shown separately</div></div><a class="view-all" href="'.acm_h($url).'">View All →</a></div>';
    echo '<div class="responsive-table" tabindex="0" role="region" aria-label="Audit Matrix by selected year"><table class="matrix cov-year-matrix"><thead><tr><th>Branch / Section</th><th>Year</th>';
    foreach ($quarters as $quarter) echo '<th>Q'.(int)$quarter.'</th>';
    echo '<th>Total</th></tr></thead><tbody>';
    $maxima = [];
    foreach ($series as $year) {
        $maximum = 1;
        foreach ($data[$year['id']]['matrix'] as $row) foreach ($quarters as $quarter) $maximum = max($maximum, abs((float)$row['q'.$quarter]));
        $maxima[$year['id']] = $maximum;
    }
    foreach (array_slice($rows, 0, 5) as $row) {
        foreach ($series as $year) {
            $value = $data[$year['id']]['matrix'][$row['branch_section']] ?? ['q1'=>0.0, 'q2'=>0.0, 'q3'=>0.0, 'q4'=>0.0, 'total'=>0.0];
            echo '<tr><td>'.acm_h($row['branch_section']).'</td><td>'.acm_h($year['label']).'</td>';
            foreach ($quarters as $quarter) {
                $amount = (float)$value['q'.$quarter];
                $alpha = .04 + .16 * abs($amount) / $maxima[$year['id']];
                $rgb = $amount < 0 ? '198,80,84' : '47,98,199';
                echo '<td style="background:rgba('.$rgb.','.number_format($alpha, 4, '.', '').')">'.ad_money($amount).'</td>';
            }
            echo '<td>'.ad_money($value['total']).'</td></tr>';
        }
    }
    if (!$rows) echo '<tr><td colspan="'.(count($quarters) + 3).'" class="empty">No activity matches the selected filters.</td></tr>';
    echo '</tbody></table></div></section>';
}


/** Present prepared KPI values together; keep the summary strip compact. */
function cov_kpi_breakdown($indicators, $series) {
    $paired = count($series) === 2;
    $pair = cov_year_pair($series);
    echo '<details class="cov-kpi-breakdown"><summary>Year breakdown <span>Amounts, records and comparison</span></summary>';
    echo '<div class="cov-kpi-breakdown-content"><table class="cov-kpi-table"><caption>Charges by selected year</caption><thead><tr><th scope="col">Charges</th>';
    if ($paired) {
        foreach ($series as $year) echo '<th scope="col">'.acm_h($year['label']).'</th>';
        echo '<th scope="col">Change · '.acm_h($pair[0]['label'].' vs '.$pair[1]['label']).'</th>';
    } else {
        echo '<th scope="col">Year</th><th scope="col">Amount / Records</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($indicators as $indicator) {
        if ($paired) {
            echo '<tr><th scope="row">'.acm_h($indicator['label']).'</th>';
            foreach ($series as $year) {
                $value = $indicator['years'][$year['id']];
                echo '<td data-label="'.acm_h($year['label']).'"><b>'.ad_money($value['amount']).'</b><small>'.ad_int($value['records']).' records</small></td>';
            }
            $new = $indicator['years'][$pair[0]['id']]['amount'];
            $old = $indicator['years'][$pair[1]['id']]['amount'];
            $difference = $new - $old;
            $percent = abs($old) > 0.000001 ? sprintf('%+.2f', $difference / abs($old) * 100).'%' : '% unavailable (zero base)';
            echo '<td data-label="'.acm_h('Change · '.$pair[0]['label'].' vs '.$pair[1]['label']).'"><b>'.acm_h(($difference > 0 ? '+' : '').ad_money($difference)).'</b><small>'.acm_h($percent).'</small></td></tr>';
        } else {
            foreach ($series as $year) {
                $value = $indicator['years'][$year['id']];
                echo '<tr><th scope="row">'.acm_h($indicator['label']).'</th><td data-label="Year">'.acm_h($year['label']).'</td><td data-label="Amount / Records"><b>'.ad_money($value['amount']).'</b><small>'.ad_int($value['records']).' records</small></td></tr>';
            }
        }
    }
    echo '</tbody></table></div></details>';
}
