<?php
/** Report context comes from the already authorized, normalized dashboard state. */
function arm_download_report_context(array $query, string $workspace, array $session, float $skuTotal): array
{
    $workspaceNames = [
        'overview' => 'Overview',
        'trends' => 'Trends',
        'location_company' => 'Location & Company',
        'analysis' => 'Analysis',
        'management' => 'Management',
    ];
    if (!isset($workspaceNames[$workspace])) {
        throw new InvalidArgumentException('Invalid report workspace.');
    }

    $labels = [
        'years' => 'Year',
        'quarters' => 'Quarter',
        'months' => 'Month',
        'companies' => 'Company',
        'business_groups' => 'SW / Ocampos',
        'locations' => 'Location',
        'warehouses' => 'Warehouse',
        'reasons' => 'Reason',
        'types' => 'Adjustment Type',
        'record_types' => 'Record Type',
        'categories' => 'Inventory Category',
        'sources' => 'Source',
        'status' => 'Status',
        'quality' => 'Data Quality',
        'alliance_code' => 'Alliance Prefix',
        'q' => 'Search',
        'search_mode' => 'Search Mode',
        'trend_period' => 'Trend Period',
    ];
    $filters = [];
    foreach ($labels as $key => $label) {
        $values = $query[$key] ?? [];
        $values = is_array($values) ? $values : [$values];
        $values = array_values(array_filter(array_map('strval', $values), static function ($value) {
            return $value !== '' && $value !== '0';
        }));
        if ($key === 'quarters') {
            $values = array_map(static function ($value) { return 'Q' . $value; }, $values);
        } elseif ($key === 'months') {
            $monthNames = [1 => 'JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
            $values = array_map(static function ($value) use ($monthNames) {
                return $monthNames[(int) $value] ?? 'Unmapped Month';
            }, $values);
        }
        $filters[] = ['label' => $label, 'value' => $values ? implode(' + ', $values) : 'All'];
    }

    return [
        'version' => 1,
        'workspace' => $workspace,
        'workspaceName' => $workspaceNames[$workspace],
        'generatedBy' => trim((string) ($session['full_name'] ?? $session['name'] ?? 'Audit User')) ?: 'Audit User',
        'filters' => $filters,
        'skuTotal' => $skuTotal,
        'dataScope' => 'Current applied dashboard filters and visible widgets. Dashboard records follow the existing posted-record scope.',
    ];
}
