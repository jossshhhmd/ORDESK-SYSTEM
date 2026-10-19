<?php
/**
 * V2.584: Company KPI Cards.
 * Per-company projection of the already authorised, filter-applied Charges rows
 * that feed Company Performance. No SQL and no new financial rules: amounts use
 * ada_is_active_charge() and record counts match ada_group_totals().
 * Every company, category and branch "bucket" carries amount/records per
 * selected year and per Monthly/Quarterly period so the browser can slice it
 * without another request.
 */

function ccs_period_positions(array $months, array $quarters): array
{
    $monthly = [];
    foreach ($months as $month) {
        $month = intval($month);
        if ($month >= 1 && $month <= 12 && in_array((int)ceil($month / 3), $quarters, true)) $monthly[] = $month;
    }
    $quarterly = [];
    foreach ($quarters as $quarter) {
        $quarter = intval($quarter);
        if ($quarter >= 1 && $quarter <= 4 && array_intersect($months, range(($quarter - 1) * 3 + 1, $quarter * 3))) $quarterly[] = $quarter;
    }
    sort($monthly);
    sort($quarterly);
    return [$monthly, $quarterly];
}

function ccs_new_bucket(array $yearKeys, int $monthCount, int $quarterCount): array
{
    $bucket = ['amount'=>0.0, 'records'=>0, 'monthly'=>[], 'quarterly'=>[], 'monthlyRecords'=>[], 'quarterlyRecords'=>[]];
    foreach ($yearKeys as $year) {
        $bucket['monthly'][$year] = array_fill(0, $monthCount, 0.0);
        $bucket['quarterly'][$year] = array_fill(0, $quarterCount, 0.0);
        $bucket['monthlyRecords'][$year] = array_fill(0, $monthCount, 0);
        $bucket['quarterlyRecords'][$year] = array_fill(0, $quarterCount, 0);
    }
    return $bucket;
}

function ccs_bucket_add(array &$bucket, float $amount, string $year, ?int $monthSlot, ?int $quarterSlot): void
{
    $bucket['amount'] += $amount;
    $bucket['records']++;
    if (!isset($bucket['monthly'][$year])) return;
    if ($monthSlot !== null) {
        $bucket['monthly'][$year][$monthSlot] += $amount;
        $bucket['monthlyRecords'][$year][$monthSlot]++;
    }
    if ($quarterSlot !== null) {
        $bucket['quarterly'][$year][$quarterSlot] += $amount;
        $bucket['quarterlyRecords'][$year][$quarterSlot]++;
    }
}

function ccs_bucket_out(array $bucket): array
{
    $bucket['amount'] = round($bucket['amount'], 2);
    foreach (['monthly', 'quarterly'] as $kind) {
        foreach ($bucket[$kind] as $year=>$values) {
            $bucket[$kind][$year] = array_map(static function ($value) { return round($value, 2); }, $values);
        }
    }
    return $bucket;
}

function ccs_payload(array $rows, array $companyTotals, array $years, array $months, array $quarters, bool $monthlyDefault,
                     string $datasetLabel, string $scopeLabel, string $recordsUrl): array
{
    [$monthPositions, $quarterPositions] = ccs_period_positions($months, $quarters);
    $monthIndex = array_flip($monthPositions);
    $quarterIndex = array_flip($quarterPositions);
    $yearKeys = array_map('strval', $years);

    // The visible company universe (zero-activity entries included, hidden
    // display entries excluded) is exactly the Company Performance list.
    $companies = [];
    foreach ($companyTotals as $row) {
        $name = (string)($row['company'] ?? '');
        if ($name === '' || isset($companies[$name])) continue;
        $entry = ccs_new_bucket($yearKeys, count($monthPositions), count($quarterPositions));
        $entry['name'] = $name;
        $entry['years'] = [];
        foreach ($yearKeys as $year) $entry['years'][$year] = ['amount'=>0.0, 'records'=>0];
        $entry['categories'] = [];
        $entry['branches'] = [];
        $companies[$name] = $entry;
    }

    foreach ($rows as $row) {
        $name = acm_normalize_company($row['company'] ?? '');
        if (!isset($companies[$name])) continue;
        $amount = ada_is_active_charge($row) ? (float)($row['charge_amount'] ?? 0) : 0.0;
        $year = (string)intval($row['report_year'] ?? 0);
        $month = intval($row['report_month'] ?? 0);
        $quarter = intval($row['report_quarter'] ?? 0);
        if ($quarter < 1 && $month >= 1) $quarter = (int)ceil($month / 3);
        $monthSlot = $monthIndex[$month] ?? null;
        $quarterSlot = $quarterIndex[$quarter] ?? null;

        $company = &$companies[$name];
        ccs_bucket_add($company, $amount, $year, $monthSlot, $quarterSlot);
        if (isset($company['years'][$year])) {
            $company['years'][$year]['amount'] += $amount;
            $company['years'][$year]['records']++;
        }

        $category = ada_upper($row['category'] ?? '');
        if ($category === '') $category = 'UNSPECIFIED';
        if (!isset($company['categories'][$category])) {
            $company['categories'][$category] = ccs_new_bucket($yearKeys, count($monthPositions), count($quarterPositions));
        }
        ccs_bucket_add($company['categories'][$category], $amount, $year, $monthSlot, $quarterSlot);

        $branch = strtoupper(trim((string)($row['branch_section'] ?? '')));
        if ($branch === '') $branch = 'UNASSIGNED';
        if (!isset($company['branches'][$branch])) {
            $company['branches'][$branch] = ccs_new_bucket($yearKeys, count($monthPositions), count($quarterPositions));
        }
        ccs_bucket_add($company['branches'][$branch], $amount, $year, $monthSlot, $quarterSlot);
        unset($company);
    }

    $bySize = static function ($a, $b) {
        return ($b['amount'] <=> $a['amount']) ?: ($b['records'] <=> $a['records']) ?: strnatcasecmp($a['label'], $b['label']);
    };
    $list = [];
    foreach ($companies as $company) {
        $categories = [];
        foreach ($company['categories'] as $key=>$bucket) {
            $categories[] = array_merge(['key'=>$key, 'label'=>$key === 'UNSPECIFIED' ? 'Unspecified' : acm_category_label($key)], ccs_bucket_out($bucket));
        }
        usort($categories, $bySize);
        $branches = [];
        foreach ($company['branches'] as $label=>$bucket) {
            $branches[] = array_merge(['label'=>$label === 'UNASSIGNED' ? 'Unassigned' : $label], ccs_bucket_out($bucket));
        }
        usort($branches, $bySize);
        foreach ($company['years'] as $year=>$value) $company['years'][$year]['amount'] = round($value['amount'], 2);
        $company = ccs_bucket_out($company);
        $company['categories'] = $categories;
        $company['branches'] = $branches;
        $list[] = $company;
    }
    usort($list, static function ($a, $b) {
        return ($b['amount'] <=> $a['amount']) ?: ($b['records'] <=> $a['records']) ?: strnatcasecmp($a['name'], $b['name']);
    });

    $monthLabels = [];
    foreach ($monthPositions as $month) $monthLabels[] = strtoupper(substr(acm_month_name($month), 0, 3));
    $quarterLabels = [];
    foreach ($quarterPositions as $quarter) $quarterLabels[] = 'Q' . $quarter;

    return [
        'dataset'=>$datasetLabel,
        'scope'=>$scopeLabel,
        'years'=>$yearKeys,
        'defaultPeriod'=>$monthlyDefault ? 'monthly' : 'quarterly',
        'periods'=>['monthly'=>$monthLabels, 'quarterly'=>$quarterLabels],
        'recordsUrl'=>$recordsUrl,
        'generatedAt'=>date('M j, Y g:i A'),
        'companies'=>$list,
    ];
}

/** Inline Company KPI Cards section for the Branch & Company workspace.
 *  A div (not section.panel) keeps it outside the shared sort/report panel scans. */
function ccs_render_section(?array $payload): void
{
    if (!$payload) return;
    $active = 0;
    foreach ($payload['companies'] as $company) if ($company['records'] > 0 || abs($company['amount']) > 0.004) $active++;
    echo '<div class="panel ccs-panel" id="company-kpis" data-ccs="' . cdv_payload($payload) . '">';
    echo '<div class="ccs-head"><div><h2>Company KPI Cards</h2><div class="sub">' . acm_h($payload['dataset'] . ' · ' . $payload['scope']) . ' · '
        . '<span data-ccs-count>' . intval($active) . ' of ' . count($payload['companies']) . ' companies active</span></div></div>';
    echo '<button type="button" class="ccs-btn" data-ccs-export hidden>Export CSV</button></div>';
    echo '<div class="ccs-toolbar" data-ccs-toolbar hidden></div>';
    echo '<div class="ccs-grid" data-ccs-grid aria-live="polite"><noscript><div class="ccs-empty">Enable JavaScript to view the company KPI cards.</div></noscript></div>';
    echo '<div class="ccs-detail" data-ccs-detail hidden aria-label="Company details"></div>';
    echo '</div>';
}

/** V2.585: slim per-company model for Download Report page 4 (same filtered numbers as the cards). */
function ccs_report_model(array $payload): array
{
    $companies = [];
    foreach ($payload['companies'] as $company) {
        $categories = [];
        foreach ($company['categories'] as $category) {
            $categories[] = ['key'=>$category['key'], 'label'=>$category['label'], 'amount'=>$category['amount']];
        }
        $companies[] = [
            'name'=>$company['name'], 'amount'=>$company['amount'], 'records'=>$company['records'],
            'branches'=>count($company['branches']), 'years'=>$company['years'],
            'monthly'=>$company['monthly'], 'quarterly'=>$company['quarterly'], 'categories'=>$categories,
        ];
    }
    return ['years'=>$payload['years'], 'defaultPeriod'=>$payload['defaultPeriod'], 'periods'=>$payload['periods'], 'companies'=>$companies];
}
