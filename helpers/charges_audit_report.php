<?php
/** V2.547: Report-only projections of already-filtered rows. No SQL or writes. */
function cov_audit_report_sources($series, $kpis, $companies, $analyticsRows, $totalRows, $years, $positions, $monthly, $periodChoices = [], $cards = null) {
    global $covGraphChoices;
    $partitions = cov_year_partition($analyticsRows, $years);
    $data = [];
    foreach ($years as $year) {
        foreach (['business_group', 'area_ho', 'branch_section'] as $field) {
            $data[$year][$field] = cov_year_index(ada_group_totals($partitions[$year], $field, 'Unspecified'), $field);
        }
        $yearTotal = array_values(array_filter($totalRows, static function ($row) use ($year) {return intval($row['report_year'] ?? 0) === $year;}));
        $data[$year]['period'] = $monthly ? ada_month_totals($yearTotal) : ada_quarter_totals($yearTotal);
    }
    $combined = $monthly ? ada_month_totals($totalRows) : ada_quarter_totals($totalRows);
    $periods = cov_year_period_rows($combined, $data, $years, 'period', $positions, $monthly);
    $groups = [];
    foreach (['business_group', 'area_ho', 'branch_section'] as $field) {
        $groups[$field] = cov_year_group_rows(ada_group_totals($analyticsRows, $field, 'Unspecified'), $data, $years, $field, $field);
    }
    $parts = [
        'kpi'=>['title'=>'KPI Summary', 'rows'=>$kpis],
        'trend'=>['title'=>'Charges Trend', 'rows'=>$periods],
        'category'=>['title'=>'Category Breakdown', 'rows'=>array_slice($kpis, 2)],
        'company_kpi'=>['title'=>'Company KPI Cards', 'rows'=>$companies, 'cards'=>$cards],
        'business'=>['title'=>'SW / Ocampos Breakdown', 'rows'=>$groups['business_group']],
        'summary'=>['title'=>'Charges Summary', 'rows'=>$periods],
        'branch'=>['title'=>'Branch / Section Performance', 'rows'=>$groups['branch_section']],
        'area'=>['title'=>'Area / H.O Performance', 'rows'=>$groups['area_ho']],
    ];
    $graphIds=['trend'=>'summary-total','summary'=>'detail-summary','category'=>'categories','company'=>'companies','business'=>'business-groups','branch'=>'branches','area'=>'areas'];
    foreach ($parts as $key=>$part) {
        // Registration adds these IDs to the signed manifest; they stay off the dashboard.
        echo '<section class="panel audit-report-source" hidden data-audit-part="'.acm_h($key).'" data-audit-model="'.cdv_payload(['graphChoices'=>$covGraphChoices[$graphIds[$key]??'']??null, 'key'=>$key, 'title'=>$part['title'], 'series'=>$series, 'rows'=>$part['rows'], 'cards'=>$part['cards'] ?? null, 'periodChoices'=>in_array($key, ['trend','summary'], true) ? $periodChoices : []]).'"><h2>'.acm_h($part['title']).'</h2></section>';
    }
}
