<?php
/* ORDESK V2.458: exact controls for the existing six-decimal stored quantities. */
function ail_controls_units($decimal)
{
    $text = trim((string) $decimal);
    if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,6}))?$/D', $text, $match)) {
        throw new Exception('Invalid quantity in Inventory reconciliation controls.');
    }
    $digits = ltrim($match[2] . str_pad($match[3] ?? '', 6, '0'), '0');
    return $digits === '' ? '0' : ($match[1] . $digits);
}

function ail_controls_add_units($a, $b)
{
    $negativeA = substr($a, 0, 1) === '-';
    $negativeB = substr($b, 0, 1) === '-';
    $left = $negativeA ? substr($a, 1) : $a;
    $right = $negativeB ? substr($b, 1) : $b;
    // Common quantities use native integer arithmetic within a proven safe range.
    $safeDigits = PHP_INT_SIZE >= 8 ? 17 : 8;
    if (strlen($left) <= $safeDigits && strlen($right) <= $safeDigits) {
        return (string) (intval($a) + intval($b));
    }
    if ($negativeA === $negativeB) {
        $result = ''; $carry = 0;
        for ($i = strlen($left) - 1, $j = strlen($right) - 1; $i >= 0 || $j >= 0 || $carry; $i--, $j--) {
            $sum = ($i >= 0 ? ord($left[$i]) - 48 : 0) + ($j >= 0 ? ord($right[$j]) - 48 : 0) + $carry;
            $result = ($sum % 10) . $result;
            $carry = intdiv($sum, 10);
        }
        return ($negativeA && $result !== '0' ? '-' : '') . $result;
    }
    $compare = strlen($left) === strlen($right) ? strcmp($left, $right) : strlen($left) - strlen($right);
    if ($compare === 0) { return '0'; }
    if ($compare < 0) { [$left, $right] = [$right, $left]; $negativeA = $negativeB; }
    $result = ''; $borrow = 0;
    for ($i = strlen($left) - 1, $j = strlen($right) - 1; $i >= 0; $i--, $j--) {
        $digit = ord($left[$i]) - 48 - ($j >= 0 ? ord($right[$j]) - 48 : 0) - $borrow;
        $borrow = $digit < 0 ? 1 : 0;
        $result = ($digit < 0 ? $digit + 10 : $digit) . $result;
    }
    $result = ltrim($result, '0');
    return $result === '' ? '0' : ($negativeA ? '-' : '') . $result;
}

function ail_controls_key($year, $month, $type)
{
    return intval($year) . '-' . str_pad((string) intval($month), 2, '0', STR_PAD_LEFT) . '|' . (string) $type;
}

function ail_controls_decimal($units)
{
    if (!is_string($units) || !preg_match('/^(?:0|-?[1-9]\d*)$/D', $units)) { return 'Unavailable'; }
    $negative = substr($units, 0, 1) === '-';
    $digits = str_pad($negative ? substr($units, 1) : $units, 7, '0', STR_PAD_LEFT);
    return ($negative ? '-' : '') . substr($digits, 0, -6) . '.' . substr($digits, -6);
}

function ail_controls_empty_bucket()
{
    return ['records' => 0, 'numeric_qty_rows' => 0, 'blank_qty_rows' => 0,
        'positive_units' => '0', 'negative_units' => '0', 'net_units' => '0'];
}

function ail_controls_add_payload(&$metrics, $payload)
{
    if (intval($metrics['inventory_controls_version'] ?? 0) !== 1) { return; }
    $type = (string) ($payload['source_record_type'] ?? '');
    // Unsupported Types already fail the original preview validation.
    if (!in_array($type, ['INVENTORY ADJUSTMENT', 'INVENTORY WORKSHEET'], true)) { return; }
    $key = ail_controls_key($payload['report_year'], $payload['report_month'], $type);
    if (!isset($metrics['inventory_controls'][$key])) { $metrics['inventory_controls'][$key] = ail_controls_empty_bucket(); }
    $bucket =& $metrics['inventory_controls'][$key];
    $bucket['records']++;
    if ($payload['item_qty'] === null) { $bucket['blank_qty_rows']++; return; }
    $bucket['numeric_qty_rows']++;
    // Match ail_record_tuple exactly; this does not change import precision.
    $units = ail_controls_units(sprintf('%.6F', (float) $payload['item_qty']));
    $bucket['net_units'] = ail_controls_add_units($bucket['net_units'], $units);
    $field = substr($units, 0, 1) === '-' ? 'negative_units' : 'positive_units';
    $bucket[$field] = ail_controls_add_units($bucket[$field], $units);
}

function ail_controls_database($conn, $batchId)
{
    $rows = ail_runtime_rows($conn,
        "SELECT report_year,report_month,source_record_type,COUNT(*) records,
            SUM(item_qty IS NOT NULL) numeric_qty_rows,SUM(item_qty IS NULL) blank_qty_rows,
            COALESCE(SUM(CASE WHEN item_qty>=0 THEN item_qty ELSE 0 END),0) qty_positive,
            COALESCE(SUM(CASE WHEN item_qty<0 THEN item_qty ELSE 0 END),0) qty_negative,
            COALESCE(SUM(item_qty),0) qty_net,
            SUM(CASE WHEN record_status='POSTED' AND source_type='EXCEL_IMPORT' THEN 0 ELSE 1 END) invalid_rows
         FROM audit_adjustment_records WHERE source_batch_id=" . intval($batchId) . "
         GROUP BY report_year,report_month,source_record_type");
    $controls = []; $types = [];
    foreach ($rows as $row) {
        if (intval($row['invalid_rows']) !== 0) {
            throw new Exception('Inventory batch contains unexpected record status or source. Records were retained for review.');
        }
        $type = (string) $row['source_record_type'];
        $key = ail_controls_key($row['report_year'], $row['report_month'], $type);
        if (isset($controls[$key])) { throw new Exception('Duplicate Inventory reconciliation group. Records were retained for review.'); }
        $controls[$key] = ['records' => intval($row['records']),
            'numeric_qty_rows' => intval($row['numeric_qty_rows']), 'blank_qty_rows' => intval($row['blank_qty_rows']),
            'positive_units' => ail_controls_units($row['qty_positive']),
            'negative_units' => ail_controls_units($row['qty_negative']),
            'net_units' => ail_controls_units($row['qty_net'])];
        $types[$type] = intval($types[$type] ?? 0) + intval($row['records']);
    }
    return ['groups' => $controls, 'types' => $types];
}

function ail_controls_difference($expected, $actual)
{
    $keys = array_unique(array_merge(array_keys($expected), array_keys($actual)));
    sort($keys, SORT_STRING);
    foreach ($keys as $key) {
        $label = str_replace('|', ' / ', $key);
        if (!isset($expected[$key]) || !isset($actual[$key])) { return $label . ': missing or extra group'; }
        foreach (['records' => 'record count', 'numeric_qty_rows' => 'numeric quantity count',
            'blank_qty_rows' => 'blank quantity count', 'positive_units' => 'positive quantity total',
            'negative_units' => 'negative quantity total', 'net_units' => 'net quantity total'] as $field => $description) {
            if (!array_key_exists($field, $expected[$key]) || !array_key_exists($field, $actual[$key])
                || (string) $expected[$key][$field] !== (string) $actual[$key][$field]) {
                return $label . ': ' . $description . ' differs';
            }
        }
    }
    return '';
}

function ail_controls_validate_source($source)
{
    $records = 0;
    foreach ($source['inventory_controls'] as $bucket) {
        if (!is_array($bucket)) { throw new Exception('Inventory preview controls are malformed. Records were retained for review.'); }
        foreach (['records', 'numeric_qty_rows', 'blank_qty_rows'] as $field) {
            if (!isset($bucket[$field]) || !is_int($bucket[$field]) || $bucket[$field] < 0) {
                throw new Exception('Inventory preview counts are malformed. Records were retained for review.');
            }
        }
        if ($bucket['records'] !== $bucket['numeric_qty_rows'] + $bucket['blank_qty_rows']) {
            throw new Exception('Inventory preview quantity counts are inconsistent. Records were retained for review.');
        }
        foreach (['positive_units', 'negative_units', 'net_units'] as $field) {
            if (!isset($bucket[$field]) || !is_string($bucket[$field])
                || !preg_match('/^(?:0|-?[1-9]\d*)$/D', $bucket[$field])) {
                throw new Exception('Inventory preview quantities are malformed. Records were retained for review.');
            }
        }
        if (substr($bucket['positive_units'], 0, 1) === '-'
            || ($bucket['negative_units'] !== '0' && substr($bucket['negative_units'], 0, 1) !== '-')
            || ail_controls_add_units($bucket['positive_units'], $bucket['negative_units']) !== $bucket['net_units']) {
            throw new Exception('Inventory preview quantity totals are inconsistent. Records were retained for review.');
        }
        $records += $bucket['records'];
    }
    if ($records !== intval($source['records'] ?? -1)) {
        throw new Exception('Inventory preview control count does not match its record count. Records were retained for review.');
    }
}

function ail_controls_reconcile($conn, $batch, $actualMetrics)
{
    $source = json_decode((string) ($batch['source_metrics_json'] ?? ''), true);
    if (!is_array($source)) { throw new Exception('Inventory preview metrics are unavailable. Records were retained for review.'); }
    $actual = ail_controls_database($conn, intval($batch['id']));
    if (intval($source['inventory_controls_version'] ?? 0) === 1) {
        if (!is_array($source['inventory_controls'] ?? null)) {
            throw new Exception('Inventory preview controls are incomplete. Records were retained for review.');
        }
        ail_controls_validate_source($source);
        $difference = ail_controls_difference($source['inventory_controls'], $actual['groups']);
        $scope = 'YEAR_MONTH_TYPE_QUANTITY_V1';
    } else {
        // Resume already-COMMITTING legacy batches without inventing missing
        // preview quantity/blank controls. NEW starts require a rebuilt preview.
        if (!is_array($source['types'] ?? null)) {
            throw new Exception('Legacy Inventory Type counts are unavailable. Records were retained for review.');
        }
        $expectedTypes = array_map('intval', $source['types']);
        $actualTypes = $actual['types'];
        ksort($expectedTypes); ksort($actualTypes);
        $difference = $expectedTypes === $actualTypes ? '' : 'Inventory Type counts differ';
        $scope = 'LEGACY_TYPE_COUNTS_ONLY';
    }
    if ($difference !== '') {
        // Retain the existing atomic, batch-scoped policy for a genuine mismatch.
        // Read/metadata errors above never invoke mismatch cleanup.
        $message = 'Inventory reconciliation failed: ' . $difference . '. Only this unpublished batch was rolled back.';
        ail_fail_async_commit($conn, intval($batch['id']), $message);
        throw new Exception($message);
    }
    $actualMetrics['types'] = $actual['types'];
    $actualMetrics['inventory_controls_version'] = 1;
    $actualMetrics['inventory_controls'] = $actual['groups'];
    $actualMetrics['inventory_control_scope'] = $scope;
    return $actualMetrics;
}
