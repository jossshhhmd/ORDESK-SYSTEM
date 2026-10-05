<?php
/* V2.459: Shared detailed dashboard SQL for normal reads and explicit warm-up. */

function arm_dashboard_breakdown_sql($workspace, $dashboardWhere, $movementExpression)
{
    if (!in_array($movementExpression, ['r.item_qty', 'r.total_amount'], true)) {
        throw new InvalidArgumentException('Invalid dashboard movement column.');
    }
    // WHERE comes from the existing escaped filter builder or validated setup year.
    switch ($workspace) {
        case 'location_company':
            return [
                'allLocations' => "SELECT
                COALESCE(NULLIF(TRIM(r.transacting_location), ''), 'UNMAPPED') AS label,
                COUNT(*) AS records,
                COALESCE(SUM(r.sku_count), 0) AS sku_total,
                COALESCE(SUM({$movementExpression}), 0) AS total
             FROM audit_adjustment_records r
             WHERE {$dashboardWhere}
             GROUP BY COALESCE(NULLIF(TRIM(r.transacting_location), ''), 'UNMAPPED')
             ORDER BY ABS(COALESCE(SUM({$movementExpression}), 0)) DESC, records DESC",
                'companyTotals' => "SELECT
                COALESCE(NULLIF(TRIM(r.company), ''), 'UNMAPPED') AS label,
                COUNT(*) AS records,
                COALESCE(SUM(r.sku_count), 0) AS sku_total,
                COALESCE(SUM({$movementExpression}), 0) AS total,
                COALESCE(
                    SUM(CASE WHEN {$movementExpression} >= 0 THEN {$movementExpression} ELSE 0 END),
                    0
                ) AS positive,
                COALESCE(
                    SUM(CASE WHEN {$movementExpression} < 0 THEN {$movementExpression} ELSE 0 END),
                    0
                ) AS negative
             FROM audit_adjustment_records r
             WHERE {$dashboardWhere}
             GROUP BY COALESCE(NULLIF(TRIM(r.company), ''), 'UNMAPPED')
             ORDER BY ABS(COALESCE(SUM({$movementExpression}), 0)) DESC, records DESC",
            ];
        case 'analysis':
            return [
                'allReasons' => "SELECT
                COALESCE(NULLIF(TRIM(r.adjustment_reason), ''), 'UNMAPPED') AS label,
                COUNT(*) AS records,
                COALESCE(SUM(r.sku_count), 0) AS sku_total,
                COALESCE(SUM({$movementExpression}), 0) AS total
             FROM audit_adjustment_records r
             WHERE {$dashboardWhere}
             GROUP BY COALESCE(NULLIF(TRIM(r.adjustment_reason), ''), 'UNMAPPED')
             ORDER BY ABS(COALESCE(SUM({$movementExpression}), 0)) DESC, records DESC",
                'allTypes' => "SELECT
                COALESCE(NULLIF(TRIM(r.adjustment_type), ''), 'UNMAPPED') AS label,
                COUNT(*) AS records,
                COALESCE(SUM(r.sku_count), 0) AS sku_total,
                COALESCE(SUM({$movementExpression}), 0) AS total
             FROM audit_adjustment_records r
             WHERE {$dashboardWhere}
             GROUP BY COALESCE(NULLIF(TRIM(r.adjustment_type), ''), 'UNMAPPED')
             ORDER BY ABS(COALESCE(SUM({$movementExpression}), 0)) DESC, records DESC",
            ];
        case 'management':
            return [
                'warehouseTotals' => "SELECT
                COALESCE(NULLIF(TRIM(r.warehouse), ''), 'UNMAPPED') AS label,
                COUNT(*) AS records,
                COALESCE(SUM(r.sku_count), 0) AS sku_total,
                COALESCE(SUM({$movementExpression}), 0) AS total
             FROM audit_adjustment_records r
             WHERE {$dashboardWhere}
             GROUP BY COALESCE(NULLIF(TRIM(r.warehouse), ''), 'UNMAPPED')
             ORDER BY ABS(COALESCE(SUM({$movementExpression}), 0)) DESC, records DESC",
                'sourceTotals' => "SELECT
                COALESCE(NULLIF(TRIM(r.source_type), ''), 'UNMAPPED') AS label,
                COUNT(*) AS records,
                COALESCE(SUM(r.sku_count), 0) AS sku_total,
                COALESCE(SUM({$movementExpression}), 0) AS total
             FROM audit_adjustment_records r
             WHERE {$dashboardWhere}
             GROUP BY COALESCE(NULLIF(TRIM(r.source_type), ''), 'UNMAPPED')
             ORDER BY ABS(COALESCE(SUM({$movementExpression}), 0)) DESC, records DESC",
            ];
        default:
            throw new InvalidArgumentException('Choose a detailed dashboard workspace.');
    }
}

function arm_dashboard_prepare_workspace($conn, $year, $workspace)
{
    $year = intval($year);
    if ($year < 2000 || $year > 2100) throw new RuntimeException('Choose a valid reporting year.');
    // Validate workspace before any query runs.
    arm_dashboard_breakdown_sql($workspace, '1=0', 'r.item_qty');
    if (!arm_perf_ready($conn)) throw new RuntimeException('Summary storage is unavailable.');
    $revision = arm_perf_revision($conn);
    if ($revision === null) throw new RuntimeException('Summary revision is unavailable.');
    $where = "1=1 AND r.report_year={$year} AND r.record_status='POSTED' AND " . arm_perf_visibility_sql();
    $monthly = arm_perf_rows($conn, arm_perf_monthly_sql($where));
    $records = 0;
    $amountRows = 0;
    $qtyRows = 0;
    foreach ($monthly as $row) {
        $records += intval($row['records']);
        $amountRows += intval($row['numeric_amount_rows']);
        $qtyRows += intval($row['numeric_qty_rows']);
    }
    $types = arm_perf_rows($conn, arm_perf_type_sql($where));
    $typeRecords = 0;
    foreach ($types as $row) $typeRecords += intval($row['records']);
    if ($typeRecords !== $records) throw new RuntimeException('Monthly/Type counts differ; retry after writes finish.');
    $movement = $amountRows === 0 && $qtyRows > 0 ? 'r.item_qty' : 'r.total_amount';
    $counts = [];
    foreach (arm_dashboard_breakdown_sql($workspace, $where, $movement) as $name => $sql) {
        $rows = arm_perf_rows($conn, $sql);
        $groupRecords = 0;
        foreach ($rows as $row) $groupRecords += intval($row['records']);
        if ($groupRecords !== $records) throw new RuntimeException('Breakdown counts differ; retry after writes finish.');
        $json = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // Existing cache bounds are preserved. Do not report oversized results as saved.
        if (count($rows) > 1000 || $json === false || strlen($json) > 1048576) {
            throw new RuntimeException('Breakdown exceeds summary cache bounds; live reporting remains available.');
        }
        $key = arm_q($conn, hash('sha256', 'V2.457|' . $sql));
        $saved = arm_rows($conn,
            "SELECT c.cache_key FROM audit_adjustment_perf_cache c
             JOIN audit_adjustment_perf_state s ON s.id=1 AND s.revision=c.revision
             WHERE c.cache_key={$key} AND c.expires_at>NOW() LIMIT 1");
        if (!$saved) throw new RuntimeException('Breakdown was read but not saved; check cache permissions or retry after writes finish.');
        $counts[$name] = count($rows);
    }
    if (arm_perf_revision($conn) !== $revision) {
        throw new RuntimeException('Records changed during preparation; retry after writes finish.');
    }
    return ['records' => $records, 'groups' => $counts];
}
